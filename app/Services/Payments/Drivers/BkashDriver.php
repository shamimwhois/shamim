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

/**
 * bKash Tokenized Checkout driver (live & provider test environment).
 */
class BkashDriver implements PaymentGatewayDriver
{
    public function driver(): string
    {
        return 'bkash';
    }

    /**
     * Compute a per-payment HMAC token attached to the bKash callback URL so
     * cancel/failure callbacks cannot be forged by unauthenticated callers.
     */
    public function callbackSignature(Payment $payment): string
    {
        return hash_hmac(
            'sha256',
            'bkash|'.$payment->id.'|'.$payment->idempotency_key,
            (string) config('app.key'),
        );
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

        $token = $this->grantToken($gateway);

        if ($token === null) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Could not obtain bKash access token. Verify bKash credentials.',
            );
        }

        $appKey = (string) $gateway->publicValue('app_key');
        $response = Http::withHeaders([
            'Authorization' => $token,
            'X-APP-Key' => $appKey,
        ])->timeout(15)->post($this->baseUrl($gateway).'/v1.2.0-beta/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => (string) $order->user_id,
            'callbackURL' => route('payments.callback', [
                'driver' => 'bkash',
                'cb_sig' => $this->callbackSignature($payment),
            ]),
            'amount' => number_format($order->total_cents / 100, 2, '.', ''),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $order->invoice_number,
        ]);

        $bkashUrl = $response->json('bkashURL');
        $bkashPaymentId = is_string($response->json('paymentID')) ? $response->json('paymentID') : null;

        if (! $response->successful() || ! is_string($bkashUrl) || $bkashPaymentId === null) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: (string) ($response->json('statusMessage') ?? 'bKash payment creation failed.'),
            );
        }

        return new PaymentInitiationResult(
            status: 'redirect',
            redirectUrl: $bkashUrl,
            providerReference: $bkashPaymentId,
            meta: ['bkash_payment_id' => $bkashPaymentId],
        );
    }

    public function verifyWebhook(Request $request, PaymentGateway $gateway): WebhookResult
    {
        $bkashPaymentId = trim((string) $request->input('paymentID', ''));
        $callbackStatus = strtolower(trim((string) $request->input('status', '')));

        if ($bkashPaymentId === '' || preg_match('/^[A-Za-z0-9._-]{1,128}$/', $bkashPaymentId) !== 1) {
            return new WebhookResult(verified: false, eventId: '', eventType: 'invalid', reason: 'Missing or invalid bKash paymentID.');
        }

        if (in_array($callbackStatus, ['cancel', 'failure'], true)) {
            $cbSig = trim((string) $request->input('cb_sig', ''));
            $matchedPayment = Payment::query()
                ->where('gateway_driver', 'bkash')
                ->where('provider_reference', $bkashPaymentId)
                ->latest('id')
                ->first();

            if ($matchedPayment === null || $cbSig === '' || ! hash_equals($this->callbackSignature($matchedPayment), $cbSig)) {
                return new WebhookResult(
                    verified: false,
                    eventId: '',
                    eventType: 'bkash.'.$callbackStatus,
                    reason: 'Invalid or missing bKash callback signature.',
                );
            }

            return new WebhookResult(
                verified: true,
                eventId: $bkashPaymentId.':'.$callbackStatus,
                eventType: 'bkash.'.$callbackStatus,
                action: $callbackStatus === 'cancel' ? 'cancel' : 'fail',
                providerReference: $bkashPaymentId,
                paymentId: $matchedPayment->id,
                expectedProviderReference: $bkashPaymentId,
            );
        }

        $token = $this->grantToken($gateway);

        if ($token === null) {
            return new WebhookResult(verified: false, eventId: $bkashPaymentId, eventType: 'bkash.execute', reason: 'Unable to authenticate with bKash.');
        }

        $execute = Http::withHeaders([
            'Authorization' => $token,
            'X-APP-Key' => (string) $gateway->publicValue('app_key'),
        ])->timeout(15)->post($this->baseUrl($gateway).'/v1.2.0-beta/tokenized/checkout/execute', [
            'paymentID' => $bkashPaymentId,
        ]);

        $trxId = is_string($execute->json('trxID')) && $execute->json('trxID') !== ''
            ? $execute->json('trxID')
            : null;

        if (! $execute->successful() || $execute->json('transactionStatus') !== 'Completed' || $trxId === null) {
            return new WebhookResult(verified: false, eventId: $bkashPaymentId, eventType: 'bkash.execute', reason: 'bKash execute verification did not complete.');
        }

        $verifiedAmountCents = is_numeric($execute->json('amount'))
            ? (int) round(((float) $execute->json('amount')) * 100)
            : null;

        $verifiedCurrency = is_string($execute->json('currency')) && trim($execute->json('currency')) !== ''
            ? strtoupper(trim($execute->json('currency')))
            : 'BDT';

        $merchantInvoice = is_string($execute->json('merchantInvoiceNumber')) && trim($execute->json('merchantInvoiceNumber')) !== ''
            ? trim($execute->json('merchantInvoiceNumber'))
            : null;

        return new WebhookResult(
            verified: true,
            eventId: $trxId,
            eventType: 'bkash.completed',
            action: 'succeed',
            providerReference: $trxId,
            verifiedAmountCents: $verifiedAmountCents,
            verifiedCurrency: $verifiedCurrency,
            meta: [
                'bkash_payment_id' => $bkashPaymentId,
                'bkash_trx_id' => $trxId,
            ],
            verifiedInvoiceNumber: $merchantInvoice,
            expectedProviderReference: $bkashPaymentId,
        );
    }

    public function refund(Payment $payment, PaymentGateway $gateway, string $reason): RefundResult
    {
        $token = $this->grantToken($gateway);
        $bkashPaymentId = is_string($payment->meta['bkash_payment_id'] ?? null)
            ? $payment->meta['bkash_payment_id']
            : '';
        $trxId = is_string($payment->meta['bkash_trx_id'] ?? null)
            ? $payment->meta['bkash_trx_id']
            : (string) ($payment->provider_reference ?? '');

        if ($token === null || $bkashPaymentId === '' || $trxId === '') {
            return new RefundResult(succeeded: false, message: 'Missing bKash access token, paymentID, or trxID.');
        }

        $response = Http::withHeaders([
            'Authorization' => $token,
            'X-APP-Key' => (string) $gateway->publicValue('app_key'),
        ])->timeout(15)->post($this->baseUrl($gateway).'/v1.2.0-beta/tokenized/checkout/payment/refund', [
            'paymentID' => $bkashPaymentId,
            'trxID' => $trxId,
            'amount' => number_format($payment->amount_cents / 100, 2, '.', ''),
            'reason' => $reason,
            'sku' => $payment->order->order_number,
        ]);

        if (! $response->successful() || $response->json('transactionStatus') !== 'Completed') {
            return new RefundResult(succeeded: false, message: (string) ($response->json('statusMessage') ?? 'bKash refund rejected.'));
        }

        return new RefundResult(
            succeeded: true,
            providerReference: is_string($response->json('refundTrxID')) ? $response->json('refundTrxID') : $trxId,
            message: 'Refund completed via bKash.',
        );
    }

    /**
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array
    {
        $errors = [];

        if ($gateway->publicValue('app_key') === null) {
            $errors[] = 'Missing bKash App Key.';
        }

        if ($gateway->publicValue('username') === null) {
            $errors[] = 'Missing bKash Merchant Username.';
        }

        if (! $gateway->hasSecret('app_secret')) {
            $errors[] = 'Missing bKash App Secret.';
        }

        if (! $gateway->hasSecret('password')) {
            $errors[] = 'Missing bKash Merchant Password.';
        }

        return $errors;
    }

    private function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->isLiveMode()
            ? 'https://tokenized.pay.bka.sh'
            : 'https://tokenized.sandbox.bka.sh';
    }

    private function grantToken(PaymentGateway $gateway): ?string
    {
        $appKey = $gateway->publicValue('app_key');
        $username = $gateway->publicValue('username');
        $appSecret = $gateway->secret('app_secret');
        $password = $gateway->secret('password');

        if ($appKey === null || $username === null || $appSecret === null || $password === null) {
            return null;
        }

        $response = Http::withHeaders([
            'username' => $username,
            'password' => $password,
        ])->timeout(15)->post($this->baseUrl($gateway).'/v1.2.0-beta/tokenized/checkout/token/grant', [
            'app_key' => $appKey,
            'app_secret' => $appSecret,
        ]);

        $token = $response->json('id_token');

        return $response->successful() && is_string($token) && $token !== '' ? $token : null;
    }
}
