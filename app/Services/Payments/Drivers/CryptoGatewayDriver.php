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
use Illuminate\Support\Facades\Http;

/**
 * Multi-Chain Cryptocurrency Payment Gateway driver (NOWPayments Invoice & IPN API v1).
 *
 * Supports BTC, ETH, USDT (TRC20/ERC20/BEP20/SOL), USDC, SOL, TON, LTC, BNB and 300+
 * networks with live & sandbox endpoints and official recursive-sorted-JSON HMAC-SHA512
 * IPN webhook signature verification (`x-nowpayments-sig`).
 */
class CryptoGatewayDriver implements PaymentGatewayDriver
{
    private const string LIVE_BASE_URL = 'https://api.nowpayments.io/v1';

    private const string SANDBOX_BASE_URL = 'https://api-sandbox.nowpayments.io/v1';

    public function driver(): string
    {
        return 'crypto';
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
        $baseUrl = $gateway->mode === 'sandbox' ? self::SANDBOX_BASE_URL : self::LIVE_BASE_URL;

        $selectedCoin = strtolower(trim((string) ($input['crypto_currency'] ?? $gateway->publicValue('default_coin') ?? '')));
        if ($selectedCoin !== '' && preg_match('/^[a-z0-9]{2,20}$/', $selectedCoin) !== 1) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Invalid cryptocurrency code selected.',
            );
        }

        $itemNames = $order->items->pluck('product_name')->filter()->implode(', ');
        $description = mb_substr($itemNames !== '' ? "{$order->order_number}: {$itemNames}" : "Order {$order->order_number}", 0, 250);

        $payload = [
            'price_amount' => round($order->total_cents / 100, 2),
            'price_currency' => strtolower($order->currency),
            'order_id' => "{$order->order_number}:{$payment->id}",
            'order_description' => $description,
            'ipn_callback_url' => route('webhooks.payments', ['driver' => 'crypto']),
            'success_url' => route('orders.invoice', $order).'?checkout=success',
            'cancel_url' => route('checkout.order', $order).'?checkout=cancelled',
            'is_fixed_rate' => true,
        ];

        if ($selectedCoin !== '') {
            $payload['pay_currency'] = $selectedCoin;
        }

        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'Content-Type' => 'application/json',
        ])
            ->timeout(20)
            ->post("{$baseUrl}/invoice", $payload);

        if (! $response->successful()) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: (string) ($response->json('message') ?? 'Crypto invoice creation failed.'),
            );
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $invoiceId = isset($body['id']) ? (string) $body['id'] : null;
        $invoiceUrl = is_string($body['invoice_url'] ?? null) ? $body['invoice_url'] : null;

        if ($invoiceUrl === null || ! str_starts_with(strtolower($invoiceUrl), 'https://')) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Crypto gateway did not return a valid HTTPS invoice checkout URL.',
            );
        }

        return new PaymentInitiationResult(
            status: 'redirect',
            redirectUrl: $invoiceUrl,
            providerReference: $invoiceId,
            meta: array_filter([
                'crypto_invoice_id' => $invoiceId,
                'crypto_pay_currency' => $selectedCoin !== '' ? strtoupper($selectedCoin) : null,
            ], static fn (mixed $v): bool => $v !== null),
        );
    }

    public function verifyWebhook(Request $request, PaymentGateway $gateway): WebhookResult
    {
        $ipnSecret = $gateway->secret('ipn_secret');
        $signatureHeader = strtolower(trim((string) $request->header('x-nowpayments-sig', '')));
        $rawBody = (string) $request->getContent();

        if ($ipnSecret === null || $signatureHeader === '' || $rawBody === '') {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Missing Crypto IPN signature or secret.',
            );
        }

        /** @var array<string, mixed>|null $payload */
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Malformed Crypto IPN JSON payload.',
            );
        }

        $sorted = $this->sortRecursive($payload);
        $canonicalJson = (string) json_encode($sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $expected = strtolower(hash_hmac('sha512', $canonicalJson, $ipnSecret));

        if (! hash_equals($expected, $signatureHeader)) {
            return new WebhookResult(
                verified: false,
                eventId: '',
                eventType: 'invalid',
                reason: 'Crypto IPN HMAC-SHA512 signature mismatch.',
            );
        }

        $status = strtolower((string) ($payload['payment_status'] ?? ''));
        $cryptoPaymentId = isset($payload['payment_id']) ? (string) $payload['payment_id'] : '';
        $invoiceId = isset($payload['invoice_id']) ? (string) $payload['invoice_id'] : null;

        // Parse order_id binding ("ORD-...:123")
        $rawOrderId = is_string($payload['order_id'] ?? null) ? trim($payload['order_id']) : '';
        $orderNumber = null;
        $paymentId = null;
        if ($rawOrderId !== '') {
            $parts = explode(':', $rawOrderId, 2);
            $orderNumber = $parts[0] !== '' ? $parts[0] : null;
            if (isset($parts[1]) && ctype_digit($parts[1])) {
                $paymentId = (int) $parts[1];
            }
        }

        $verifiedAmountCents = is_numeric($payload['price_amount'] ?? null)
            ? (int) round(((float) $payload['price_amount']) * 100)
            : null;
        $verifiedCurrency = is_string($payload['price_currency'] ?? null) && $payload['price_currency'] !== ''
            ? strtoupper($payload['price_currency'])
            : null;

        // Only full confirmed/finished settlements succeed; partial payments are never auto-fulfilled.
        $action = match ($status) {
            'finished', 'confirmed' => 'succeed',
            'failed' => 'fail',
            'expired' => 'cancel',
            'refunded' => 'refund',
            default => 'ignore',
        };

        $eventId = $cryptoPaymentId !== ''
            ? "crypto:{$cryptoPaymentId}:{$status}"
            : 'crypto:'.hash('sha256', $canonicalJson);

        return new WebhookResult(
            verified: true,
            eventId: $eventId,
            eventType: "crypto.{$status}",
            action: $action,
            providerReference: $invoiceId ?? ($cryptoPaymentId !== '' ? $cryptoPaymentId : null),
            paymentId: $paymentId,
            verifiedAmountCents: $verifiedAmountCents,
            verifiedCurrency: $verifiedCurrency,
            verifiedOrderNumber: $orderNumber,
            meta: array_filter([
                'crypto_payment_id' => $cryptoPaymentId !== '' ? $cryptoPaymentId : null,
                'crypto_invoice_id' => $invoiceId,
                'crypto_pay_currency' => is_string($payload['pay_currency'] ?? null) ? strtoupper($payload['pay_currency']) : null,
                'crypto_pay_amount' => isset($payload['pay_amount']) ? (string) $payload['pay_amount'] : null,
                'crypto_actually_paid' => isset($payload['actually_paid']) ? (string) $payload['actually_paid'] : null,
                'crypto_pay_address' => is_string($payload['pay_address'] ?? null) ? $payload['pay_address'] : null,
            ], static fn (mixed $v): bool => $v !== null),
        );
    }

    public function refund(Payment $payment, PaymentGateway $gateway, string $reason): RefundResult
    {
        return new RefundResult(
            succeeded: false,
            message: 'On-chain cryptocurrency transactions are irreversible via API. Send the refund manually to the customer wallet address and record the transaction hash.',
        );
    }

    /**
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array
    {
        $errors = [];

        $apiKey = $gateway->secret('api_key') ?? '';
        $ipnSecret = $gateway->secret('ipn_secret') ?? '';

        if (strlen($apiKey) < 12) {
            $errors[] = 'Crypto Gateway API Key (NOWPayments) is required (min 12 characters).';
        }

        if (strlen($ipnSecret) < 12) {
            $errors[] = 'Crypto Gateway IPN Signing Secret is required (min 12 characters).';
        }

        return $errors;
    }

    /**
     * Recursively sort associative arrays by key for NOWPayments canonical HMAC-SHA512 verification.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function sortRecursive(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursive($value);
            }
        }

        return $data;
    }
}
