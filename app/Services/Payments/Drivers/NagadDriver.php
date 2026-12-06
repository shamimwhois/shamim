<?php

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
use OpenSSLAsymmetricKey;

/**
 * Nagad Merchant Checkout v0.2.0 driver using native OpenSSL RSA-SHA256
 * encryption, response decryption, and signature verification.
 */
class NagadDriver implements PaymentGatewayDriver
{
    public function driver(): string
    {
        return 'nagad';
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

        $merchantId = (string) $gateway->publicValue('merchant_id');
        $merchantNumber = (string) $gateway->publicValue('merchant_number');
        $privateKey = $this->loadPrivateKey((string) $gateway->secret('merchant_private_key'));
        $publicKey = $this->loadPublicKey((string) $gateway->secret('nagad_public_key'));

        if ($privateKey === null || $publicKey === null) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Nagad RSA PEM keys could not be loaded.',
            );
        }

        $baseUrl = $this->baseUrl($gateway);
        $dateTime = now()->format('YmdHis');
        $challenge = bin2hex(random_bytes(16));

        $initPayloadJson = json_encode([
            'merchantId' => $merchantId,
            'datetime' => $dateTime,
            'orderId' => $order->order_number,
            'challenge' => $challenge,
        ], JSON_THROW_ON_ERROR);

        $encryptedInit = $this->encryptWithPublicKey($initPayloadJson, $publicKey);
        $signedInit = $this->signWithPrivateKey($initPayloadJson, $privateKey);

        if ($encryptedInit === null || $signedInit === null) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Failed to encrypt or sign Nagad initialization payload.',
            );
        }

        $headers = [
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-Client-Type' => 'PC_WEB',
            'X-KM-IP-V4' => request()->ip() ?? '127.0.0.1',
        ];

        $initResponse = Http::withHeaders($headers)
            ->timeout(15)
            ->post($baseUrl.'/api/dfs/check-out/initialize/'.rawurlencode($merchantId).'/'.rawurlencode($order->order_number), [
                'accountNumber' => $merchantNumber,
                'dateTime' => $dateTime,
                'sensitiveData' => $encryptedInit,
                'signature' => $signedInit,
            ]);

        if (! $initResponse->successful()) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: (string) ($initResponse->json('message') ?? 'Nagad checkout initialization failed.'),
            );
        }

        $respSensitive = $initResponse->json('sensitiveData');
        $respSignature = $initResponse->json('signature');

        if (! is_string($respSensitive) || ! is_string($respSignature)) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Nagad initialization response missing encrypted sensitiveData or signature.',
            );
        }

        $decryptedJson = $this->decryptWithPrivateKey($respSensitive, $privateKey);

        if ($decryptedJson === null || ! $this->verifyWithPublicKey($decryptedJson, $respSignature, $publicKey)) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Nagad initialization response failed RSA signature verification.',
            );
        }

        /** @var array<string, mixed>|null $initData */
        $initData = json_decode($decryptedJson, true);
        $paymentReferenceId = is_string($initData['paymentReferenceId'] ?? null) ? trim($initData['paymentReferenceId']) : null;
        $respChallenge = is_string($initData['challenge'] ?? null) ? $initData['challenge'] : null;

        if ($paymentReferenceId === null || preg_match('/^[A-Za-z0-9._-]{1,128}$/', $paymentReferenceId) !== 1 || $respChallenge === null) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Nagad decrypted response did not include a valid paymentReferenceId or challenge.',
            );
        }

        $completePayloadJson = json_encode([
            'merchantId' => $merchantId,
            'orderId' => $order->order_number,
            'currencyCode' => '050',
            'amount' => number_format($order->total_cents / 100, 2, '.', ''),
            'challenge' => $respChallenge,
        ], JSON_THROW_ON_ERROR);

        $encryptedComplete = $this->encryptWithPublicKey($completePayloadJson, $publicKey);
        $signedComplete = $this->signWithPrivateKey($completePayloadJson, $privateKey);

        if ($encryptedComplete === null || $signedComplete === null) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Failed to encrypt or sign Nagad order completion payload.',
            );
        }

        $completeResponse = Http::withHeaders($headers)
            ->timeout(15)
            ->post($baseUrl.'/api/dfs/check-out/complete/'.rawurlencode($paymentReferenceId), [
                'sensitiveData' => $encryptedComplete,
                'signature' => $signedComplete,
                'merchantCallbackURL' => route('payments.callback', ['driver' => 'nagad']),
                'additionalMerchantInfo' => [
                    'order_number' => $order->order_number,
                ],
            ]);

        $callBackUrl = $completeResponse->json('callBackUrl');

        if (! $completeResponse->successful() || ! is_string($callBackUrl)) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: (string) ($completeResponse->json('message') ?? 'Nagad checkout completion failed.'),
            );
        }

        return new PaymentInitiationResult(
            status: 'redirect',
            redirectUrl: $callBackUrl,
            providerReference: $paymentReferenceId,
            meta: ['nagad_payment_ref_id' => $paymentReferenceId],
        );
    }

    public function verifyWebhook(Request $request, PaymentGateway $gateway): WebhookResult
    {
        $refId = trim((string) $request->input('payment_ref_id', ''));

        if ($refId === '' || preg_match('/^[A-Za-z0-9._-]{1,128}$/', $refId) !== 1) {
            return new WebhookResult(verified: false, eventId: '', eventType: 'invalid', reason: 'Missing or invalid Nagad payment_ref_id.');
        }

        $verify = Http::timeout(15)->get($this->baseUrl($gateway).'/api/dfs/verify/payment/'.rawurlencode($refId));

        if (! $verify->successful()) {
            return new WebhookResult(verified: false, eventId: $refId, eventType: 'nagad.verify', reason: 'Nagad verification API request failed.');
        }

        $expectedMerchantId = trim((string) $gateway->publicValue('merchant_id', ''));
        $verifiedMerchantId = trim((string) $verify->json('merchantId', ''));
        if ($expectedMerchantId !== '' && $verifiedMerchantId !== '' && ! hash_equals($expectedMerchantId, $verifiedMerchantId)) {
            return new WebhookResult(
                verified: false,
                eventId: $refId,
                eventType: 'nagad.merchant_mismatch',
                reason: 'Nagad verification merchantId does not match configured merchant_id.',
            );
        }

        // Derive action strictly from Nagad's server-verified response — never trust caller query status or payment_id.
        $verifiedStatus = strtoupper(trim((string) $verify->json('status', '')));
        $action = match (true) {
            $verifiedStatus === 'SUCCESS' => 'succeed',
            $verifiedStatus === 'CANCELLED' => 'cancel',
            in_array($verifiedStatus, ['FAILED', 'ABORTED'], true) => 'fail',
            default => 'ignore',
        };

        $verifiedAmountCents = is_numeric($verify->json('amount'))
            ? (int) round(((float) $verify->json('amount')) * 100)
            : null;

        $verifiedOrderNumber = is_string($verify->json('orderId')) && trim($verify->json('orderId')) !== ''
            ? trim($verify->json('orderId'))
            : null;

        $issuerRef = is_string($verify->json('issuerPaymentRefNo')) && $verify->json('issuerPaymentRefNo') !== ''
            ? $verify->json('issuerPaymentRefNo')
            : null;

        return new WebhookResult(
            verified: true,
            eventId: $refId.':'.($verifiedStatus !== '' ? $verifiedStatus : 'UNKNOWN'),
            eventType: 'nagad.'.$verifiedStatus,
            action: $action,
            providerReference: $issuerRef ?? $refId,
            verifiedAmountCents: $verifiedAmountCents,
            verifiedCurrency: 'BDT',
            verifiedOrderNumber: $verifiedOrderNumber,
            meta: array_filter([
                'nagad_payment_ref_id' => $refId,
                'nagad_issuer_ref' => $issuerRef,
            ], fn (mixed $v): bool => $v !== null),
            expectedProviderReference: $refId,
        );
    }

    public function refund(Payment $payment, PaymentGateway $gateway, string $reason): RefundResult
    {
        if ($payment->provider_reference === null || $payment->provider_reference === '') {
            return new RefundResult(
                succeeded: false,
                message: 'Missing Nagad issuer payment reference required for merchant portal refund settlement.',
            );
        }

        return new RefundResult(
            succeeded: true,
            providerReference: $payment->provider_reference,
            message: 'Refund logged for Nagad merchant portal settlement (ref '.$payment->provider_reference.'): '.$reason,
        );
    }

    /**
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array
    {
        $errors = [];

        if ($gateway->publicValue('merchant_id') === null) {
            $errors[] = 'Missing Nagad Merchant ID.';
        }

        if ($gateway->publicValue('merchant_number') === null) {
            $errors[] = 'Missing Nagad Merchant Number.';
        }

        $privateKeyPem = $gateway->secret('merchant_private_key');
        if ($privateKeyPem === null) {
            $errors[] = 'Missing Nagad Merchant Private Key (PEM).';
        } elseif ($this->loadPrivateKey($privateKeyPem) === null) {
            $errors[] = 'Nagad Merchant Private Key is not a valid PEM private key.';
        }

        $publicKeyPem = $gateway->secret('nagad_public_key');
        if ($publicKeyPem === null) {
            $errors[] = 'Missing Nagad Public Key (PEM).';
        } elseif ($this->loadPublicKey($publicKeyPem) === null) {
            $errors[] = 'Nagad Public Key is not a valid PEM public key.';
        }

        return $errors;
    }

    private function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->isLiveMode()
            ? 'https://api.mynagad.com'
            : 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0';
    }

    private function loadPrivateKey(string $pem): ?OpenSSLAsymmetricKey
    {
        $key = @openssl_pkey_get_private($pem);

        return $key instanceof OpenSSLAsymmetricKey ? $key : null;
    }

    private function loadPublicKey(string $pem): ?OpenSSLAsymmetricKey
    {
        $key = @openssl_pkey_get_public($pem);

        return $key instanceof OpenSSLAsymmetricKey ? $key : null;
    }

    private function encryptWithPublicKey(string $plaintext, OpenSSLAsymmetricKey $publicKey): ?string
    {
        $encrypted = '';

        if (! @openssl_public_encrypt($plaintext, $encrypted, $publicKey, OPENSSL_PKCS1_PADDING)) {
            return null;
        }

        return base64_encode($encrypted);
    }

    private function decryptWithPrivateKey(string $encodedCiphertext, OpenSSLAsymmetricKey $privateKey): ?string
    {
        $decoded = base64_decode($encodedCiphertext, true);

        if ($decoded === false) {
            return null;
        }

        $decrypted = '';

        if (! @openssl_private_decrypt($decoded, $decrypted, $privateKey, OPENSSL_PKCS1_PADDING)) {
            return null;
        }

        return $decrypted;
    }

    private function signWithPrivateKey(string $plaintext, OpenSSLAsymmetricKey $privateKey): ?string
    {
        $signature = '';

        if (! @openssl_sign($plaintext, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        return base64_encode($signature);
    }

    private function verifyWithPublicKey(string $plaintext, string $encodedSignature, OpenSSLAsymmetricKey $publicKey): bool
    {
        $decoded = base64_decode($encodedSignature, true);

        if ($decoded === false) {
            return false;
        }

        return @openssl_verify($plaintext, $decoded, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }
}
