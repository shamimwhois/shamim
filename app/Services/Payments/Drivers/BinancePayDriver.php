<?php

declare(strict_types=1);

namespace App\Services\Payments\Drivers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentGatewayDriver;
use App\Services\Payments\PaymentInitiationResult;
use App\Services\Payments\RefundResult;
use App\Services\Payments\WebhookResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Official Binance Pay Merchant API v3 driver.
 *
 * - Outbound API requests signed with HMAC-SHA512 (`BinancePay-Timestamp`, `BinancePay-Nonce`,
 *   `BinancePay-Certificate-SN`, `BinancePay-Signature`).
 * - Inbound webhooks verified via RSA-SHA256 (`openssl_verify`) using either the configured
 *   merchant webhook public key PEM or Binance Pay's official `/certificates` public key,
 *   plus a 5-minute replay timestamp window.
 * - Full API refund support via `/binancepay/openapi/order/refund`.
 */
class BinancePayDriver implements PaymentGatewayDriver
{
    private const string BASE_URL = 'https://bpay.binanceapi.com';

    public function driver(): string
    {
        return 'binance';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function initiate(Order $order, Payment $payment, PaymentGateway $gateway, array $input = []): PaymentInitiationResult
    {
        $errors = $this->readinessErrors($gateway);

        if ($errors !== []) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: implode(' ', $errors),
            );
        }

        $apiKey = (string) $gateway->secret('api_key');
        $apiSecret = (string) $gateway->secret('api_secret');

        $merchantTradeNo = $this->merchantTradeNo($order, $payment);
        $amountDecimal = number_format($order->total_cents / 100, 2, '.', '');
        $currency = strtoupper($order->currency);

        $goodsDetails = [];
        foreach ($order->items as $item) {
            $goodsDetails[] = [
                'goodsType' => '02', // Virtual Goods / Software License
                'goodsCategory' => 'Z000',
                'referenceGoodsId' => (string) ($item->product_id ?? $item->id),
                'goodsName' => mb_substr($item->product_name, 0, 250),
                'goodsDetail' => "v{$item->product_version} ({$item->license_type->value})",
            ];
        }

        if ($goodsDetails === []) {
            $goodsDetails[] = [
                'goodsType' => '02',
                'goodsCategory' => 'Z000',
                'referenceGoodsId' => $order->order_number,
                'goodsName' => "Order {$order->order_number}",
            ];
        }

        $payload = [
            'env' => [
                'terminalType' => 'WEB',
            ],
            'merchantTradeNo' => $merchantTradeNo,
            'fiatAmount' => $amountDecimal,
            'fiatCurrency' => $currency,
            'description' => "Order {$order->order_number} ({$order->invoice_number})",
            'returnUrl' => route('orders.invoice', $order).'?checkout=success',
            'cancelUrl' => route('checkout.order', $order).'?checkout=cancelled',
            'webhookUrl' => route('webhooks.payments', ['driver' => 'binance']),
            'passThroughInfo' => (string) json_encode([
                'payment_id' => $payment->id,
                'order_number' => $order->order_number,
                'currency' => $currency,
            ], JSON_UNESCAPED_SLASHES),
            'goodsDetails' => $goodsDetails,
        ];

        $supportedAssets = trim((string) ($gateway->publicValue('supported_assets') ?? ''));
        if ($supportedAssets !== '') {
            $payload['supportPayCurrency'] = strtoupper(str_replace(' ', '', $supportedAssets));
        }

        $jsonBody = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response = Http::withHeaders($this->signedHeaders($apiKey, $apiSecret, $jsonBody))
            ->withBody($jsonBody, 'application/json')
            ->timeout(20)
            ->post(self::BASE_URL.'/binancepay/openapi/v3/order');

        if (! $response->successful()) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: (string) ($response->json('errorMessage') ?? 'Binance Pay order creation failed.'),
            );
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        if (strtoupper((string) ($body['status'] ?? '')) !== 'SUCCESS' || ! is_array($body['data'] ?? null)) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: (string) ($body['errorMessage'] ?? 'Binance Pay rejected the checkout order.'),
            );
        }

        /** @var array<string, mixed> $data */
        $data = $body['data'];
        $prepayId = is_string($data['prepayId'] ?? null) ? $data['prepayId'] : null;
        $checkoutUrl = is_string($data['universalUrl'] ?? null) && $data['universalUrl'] !== ''
            ? $data['universalUrl']
            : (is_string($data['checkoutUrl'] ?? null) ? $data['checkoutUrl'] : null);

        if ($checkoutUrl === null || ! str_starts_with(strtolower($checkoutUrl), 'https://')) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Binance Pay did not return a valid HTTPS checkout URL.',
            );
        }

        return new PaymentInitiationResult(
            status: 'redirect',
            redirectUrl: $checkoutUrl,
            providerReference: $prepayId ?? $merchantTradeNo,
            meta: array_filter([
                'binance_prepay_id' => $prepayId,
                'binance_merchant_trade_no' => $merchantTradeNo,
                'binance_qrcode_link' => is_string($data['qrcodeLink'] ?? null) ? $data['qrcodeLink'] : null,
            ], static fn (mixed $v): bool => $v !== null),
        );
    }

    public function verifyWebhook(Request $request, PaymentGateway $gateway): WebhookResult
    {
        $timestamp = trim((string) $request->header('BinancePay-Timestamp', ''));
        $nonce = trim((string) $request->header('BinancePay-Nonce', ''));
        $signatureHeader = trim((string) $request->header('BinancePay-Signature', ''));
        $certSn = trim((string) $request->header('BinancePay-Certificate-SN', ''));
        $rawBody = (string) $request->getContent();

        if ($timestamp === '' || $nonce === '' || $signatureHeader === '' || $rawBody === '' || ! ctype_digit($timestamp)) {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Missing Binance Pay signature headers or payload.',
            );
        }

        // BinancePay-Timestamp is epoch milliseconds — enforce 5-minute replay window.
        $timestampSeconds = intdiv((int) $timestamp, 1000);
        if (abs(time() - $timestampSeconds) > 300) {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Expired or invalid Binance Pay webhook timestamp.',
            );
        }

        $publicKeyPem = $this->resolveWebhookPublicKey($gateway, $certSn);
        if ($publicKeyPem === null) {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Unable to resolve Binance Pay webhook RSA public key.',
            );
        }

        $decodedSig = base64_decode($signatureHeader, true);
        if (! is_string($decodedSig) || $decodedSig === '') {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Malformed Binance Pay signature encoding.',
            );
        }

        $signedPayload = "{$timestamp}\n{$nonce}\n{$rawBody}\n";
        $verifiedSig = openssl_verify($signedPayload, $decodedSig, $publicKeyPem, OPENSSL_ALGO_SHA256);

        if ($verifiedSig !== 1) {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Binance Pay RSA-SHA256 webhook signature mismatch.',
            );
        }

        /** @var array<string, mixed>|null $envelope */
        $envelope = json_decode($rawBody, true);
        if (! is_array($envelope)) {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Malformed Binance Pay webhook JSON envelope.',
            );
        }

        $bizType = strtoupper((string) ($envelope['bizType'] ?? ''));
        $bizStatus = strtoupper((string) ($envelope['bizStatus'] ?? ''));
        $bizId = (string) ($envelope['bizIdStr'] ?? $envelope['bizId'] ?? '');

        $rawData = $envelope['data'] ?? null;
        /** @var array<string, mixed> $data */
        $data = is_string($rawData)
            ? (is_array($decodedData = json_decode($rawData, true)) ? $decodedData : [])
            : (is_array($rawData) ? $rawData : []);

        $passThrough = [];
        if (is_string($data['passThroughInfo'] ?? null) && $data['passThroughInfo'] !== '') {
            $decodedPass = json_decode($data['passThroughInfo'], true);
            if (is_array($decodedPass)) {
                $passThrough = $decodedPass;
            }
        }

        $paymentId = isset($passThrough['payment_id']) && is_numeric($passThrough['payment_id'])
            ? (int) $passThrough['payment_id']
            : null;
        $orderNumber = is_string($passThrough['order_number'] ?? null) && $passThrough['order_number'] !== ''
            ? $passThrough['order_number']
            : null;

        $prepayId = is_string($data['prepayId'] ?? null) && $data['prepayId'] !== ''
            ? $data['prepayId']
            : ($bizId !== '' ? $bizId : null);
        $transactionId = is_string($data['transactionId'] ?? null) && $data['transactionId'] !== ''
            ? $data['transactionId']
            : null;

        // Parse fiat/order total accurately (orderAmount / totalFee are decimal strings like "49.00")
        $rawAmount = $data['totalFee'] ?? $data['orderAmount'] ?? null;
        $verifiedAmountCents = is_numeric($rawAmount)
            ? (int) round(((float) $rawAmount) * 100)
            : null;

        $rawCurrency = is_string($data['currency'] ?? null) && $data['currency'] !== ''
            ? strtoupper($data['currency'])
            : (is_string($passThrough['currency'] ?? null) ? strtoupper($passThrough['currency']) : null);

        // Treat 1:1 USD stablecoins (USDT/USDC/BUSD) cleanly against USD orders if fiat currency wasn't echoed.
        if ($rawCurrency !== null && in_array($rawCurrency, ['USDT', 'USDC', 'BUSD'], true) && ($passThrough['currency'] ?? null) === 'USD') {
            $rawCurrency = 'USD';
        }

        $action = match (true) {
            $bizType === 'PAY' && $bizStatus === 'PAY_SUCCESS' => 'succeed',
            $bizType === 'PAY' && $bizStatus === 'PAY_CLOSED' => 'cancel',
            $bizType === 'PAY_REFUND' && $bizStatus === 'REFUND_SUCCESS' => 'refund',
            default => 'ignore',
        };

        $eventId = $bizId !== ''
            ? "binance:{$bizType}:{$bizStatus}:{$bizId}"
            : 'binance:'.hash('sha256', $rawBody);

        return new WebhookResult(
            verified: true,
            eventId: $eventId,
            eventType: "{$bizType}:{$bizStatus}",
            action: $action,
            providerReference: $prepayId,
            paymentId: $paymentId,
            verifiedAmountCents: $verifiedAmountCents,
            verifiedCurrency: $rawCurrency,
            verifiedOrderNumber: $orderNumber,
            meta: array_filter([
                'binance_prepay_id' => $prepayId,
                'binance_transaction_id' => $transactionId,
                'binance_merchant_trade_no' => is_string($data['merchantTradeNo'] ?? null) ? $data['merchantTradeNo'] : null,
                'binance_paid_currency' => is_string($data['currency'] ?? null) ? strtoupper($data['currency']) : null,
            ], static fn (mixed $v): bool => $v !== null),
        );
    }

    public function refund(Payment $payment, PaymentGateway $gateway, string $reason): RefundResult
    {
        $apiKey = $gateway->secret('api_key');
        $apiSecret = $gateway->secret('api_secret');

        if ($apiKey === null || $apiSecret === null) {
            return new RefundResult(succeeded: false, message: 'Binance Pay API credentials are missing.');
        }

        $prepayId = is_string($payment->meta['binance_prepay_id'] ?? null)
            ? $payment->meta['binance_prepay_id']
            : $payment->provider_reference;

        if ($prepayId === null || $prepayId === '') {
            return new RefundResult(succeeded: false, message: 'Missing Binance Pay prepayId reference for refund.');
        }

        $payload = [
            'refundRequestId' => 'RF'.substr(hash('sha256', 'refund:'.$payment->idempotency_key), 0, 28),
            'prepayId' => $prepayId,
            'refundAmount' => number_format($payment->amount_cents / 100, 2, '.', ''),
            'refundReason' => mb_substr(trim($reason) !== '' ? trim($reason) : 'Customer refund', 0, 250),
        ];

        $jsonBody = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response = Http::withHeaders($this->signedHeaders($apiKey, $apiSecret, $jsonBody))
            ->withBody($jsonBody, 'application/json')
            ->timeout(20)
            ->post(self::BASE_URL.'/binancepay/openapi/order/refund');

        if (! $response->successful() || strtoupper((string) $response->json('status')) !== 'SUCCESS') {
            return new RefundResult(
                succeeded: false,
                message: (string) ($response->json('errorMessage') ?? 'Binance Pay refund API rejected the request.'),
            );
        }

        return new RefundResult(
            succeeded: true,
            providerReference: is_string($response->json('data.refundId')) ? (string) $response->json('data.refundId') : null,
            message: 'Binance Pay refund initiated successfully.',
        );
    }

    /**
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array
    {
        $errors = [];

        $apiKey = $gateway->secret('api_key') ?? '';
        $apiSecret = $gateway->secret('api_secret') ?? '';
        $webhookPem = trim((string) ($gateway->secret('webhook_public_key') ?? ''));

        if (strlen($apiKey) < 16) {
            $errors[] = 'Binance Pay API Key (Certificate SN) is required (min 16 characters).';
        }

        if (strlen($apiSecret) < 16) {
            $errors[] = 'Binance Pay API Secret is required (min 16 characters).';
        }

        if ($webhookPem !== '' && openssl_pkey_get_public($webhookPem) === false) {
            $errors[] = 'Binance Pay Webhook RSA Public Key is not a valid PEM public key.';
        }

        return $errors;
    }

    /**
     * Build official Binance Pay HMAC-SHA512 signed request headers.
     *
     * @return array<string, string>
     */
    private function signedHeaders(string $apiKey, string $apiSecret, string $jsonBody): array
    {
        $timestamp = (string) (int) floor(microtime(true) * 1000);
        $nonce = $this->generateAlphaNonce();
        $payload = "{$timestamp}\n{$nonce}\n{$jsonBody}\n";
        $signature = strtoupper(hash_hmac('sha512', $payload, $apiSecret));

        return [
            'Content-Type' => 'application/json',
            'BinancePay-Timestamp' => $timestamp,
            'BinancePay-Nonce' => $nonce,
            'BinancePay-Certificate-SN' => $apiKey,
            'BinancePay-Signature' => $signature,
        ];
    }

    private function generateAlphaNonce(): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $out = '';
        for ($i = 0; $i < 32; $i++) {
            $out .= $alphabet[random_int(0, 51)];
        }

        return $out;
    }

    private function merchantTradeNo(Order $order, Payment $payment): string
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', $order->order_number) ?? 'ORD';

        return substr('BP'.$payment->id.$clean.Str::upper(substr(hash('sha256', $payment->idempotency_key), 0, 8)), 0, 32);
    }

    private function resolveWebhookPublicKey(PaymentGateway $gateway, string $certSn): ?string
    {
        $configured = trim((string) ($gateway->secret('webhook_public_key') ?? ''));
        if ($configured !== '' && openssl_pkey_get_public($configured) !== false) {
            return $configured;
        }

        $apiKey = $gateway->secret('api_key');
        $apiSecret = $gateway->secret('api_secret');
        if ($apiKey === null || $apiSecret === null) {
            return null;
        }

        $cacheKey = 'binance_pay.cert.'.hash('sha256', $certSn !== '' ? $certSn : $apiKey);
        /** @var string|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '' && openssl_pkey_get_public($cached) !== false) {
            return $cached;
        }

        $jsonBody = '{}';
        $response = Http::withHeaders($this->signedHeaders($apiKey, $apiSecret, $jsonBody))
            ->withBody($jsonBody, 'application/json')
            ->timeout(12)
            ->post(self::BASE_URL.'/binancepay/openapi/certificates');

        if (! $response->successful() || ! is_array($response->json('data'))) {
            return null;
        }

        /** @var list<array<string, mixed>> $certs */
        $certs = $response->json('data');
        foreach ($certs as $cert) {
            $serial = (string) ($cert['certSerial'] ?? '');
            $pem = (string) ($cert['certPublic'] ?? '');
            if ($pem === '' || openssl_pkey_get_public($pem) === false) {
                continue;
            }
            if ($certSn === '' || hash_equals($serial, $certSn)) {
                Cache::put($cacheKey, $pem, now()->addHours(12));

                return $pem;
            }
        }

        return null;
    }
}
