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
 * SSLCommerz v4 Gateway driver supporting Bangladesh and international settlements.
 */
class SslCommerzDriver implements PaymentGatewayDriver
{
    public function driver(): string
    {
        return 'sslcommerz';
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

        $customerPhone = is_string($input['billing_phone'] ?? null) ? trim($input['billing_phone']) : '';

        if ($customerPhone === '' || strlen(preg_replace('/[^0-9]/', '', $customerPhone) ?? '') < 7) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'A valid customer phone number is required for SSLCommerz checkout.',
            );
        }

        $storeId = (string) $gateway->publicValue('store_id');
        $storePassword = (string) $gateway->secret('store_password');
        $baseUrl = $this->baseUrl($gateway);

        $response = Http::asForm()
            ->timeout(15)
            ->post($baseUrl.'/gwprocess/v4/api.php', [
                'store_id' => $storeId,
                'store_passwd' => $storePassword,
                'total_amount' => number_format($order->total_cents / 100, 2, '.', ''),
                'currency' => strtoupper($order->currency),
                'tran_id' => $payment->idempotency_key,
                'success_url' => route('orders.invoice', $order).'?checkout=success',
                'fail_url' => route('checkout.order', $order).'?checkout=failed',
                'cancel_url' => route('checkout.order', $order).'?checkout=cancelled',
                'ipn_url' => route('webhooks.payments', ['driver' => 'sslcommerz']),
                'cus_name' => $order->billing_name,
                'cus_email' => $order->billing_email,
                'cus_add1' => $order->billing_address ?: 'Digital Delivery',
                'cus_city' => 'Digital Delivery',
                'cus_country' => 'Bangladesh',
                'cus_phone' => $customerPhone,
                'shipping_method' => 'NO',
                'product_name' => $order->items->pluck('product_name')->implode(', '),
                'product_category' => 'Digital Software',
                'product_profile' => 'non-physical-goods',
                'value_a' => (string) $payment->id,
                'value_b' => $order->order_number,
            ]);

        if (! $response->successful() || $response->json('status') !== 'SUCCESS' || ! is_string($response->json('GatewayPageURL'))) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: (string) ($response->json('failedreason') ?? 'SSLCommerz session initiation failed.'),
            );
        }

        $sessionKey = is_string($response->json('sessionkey')) ? $response->json('sessionkey') : null;

        return new PaymentInitiationResult(
            status: 'redirect',
            redirectUrl: (string) $response->json('GatewayPageURL'),
            providerReference: $sessionKey,
            meta: array_filter([
                'sslcommerz_tran_id' => $payment->idempotency_key,
                'sslcommerz_sessionkey' => $sessionKey,
            ], fn (mixed $v): bool => $v !== null),
        );
    }

    public function verifyWebhook(Request $request, PaymentGateway $gateway): WebhookResult
    {
        $storeId = $gateway->publicValue('store_id');
        $storePassword = $gateway->secret('store_password');
        $valId = trim((string) $request->input('val_id', ''));
        $tranId = trim((string) $request->input('tran_id', ''));

        if ($storeId === null || $storePassword === null || $valId === '' || $tranId === '') {
            return new WebhookResult(verified: false, eventId: '', eventType: 'invalid', reason: 'Missing SSLCommerz validation parameters.');
        }

        $validation = Http::timeout(15)->get($this->baseUrl($gateway).'/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => $storeId,
            'store_passwd' => $storePassword,
            'format' => 'json',
        ]);

        if (! $validation->successful()) {
            return new WebhookResult(verified: false, eventId: $valId, eventType: 'ipn', reason: 'SSLCommerz validation API unreachable.');
        }

        $validatedTranId = trim((string) $validation->json('tran_id', ''));

        if ($validatedTranId === '' || ! hash_equals($tranId, $validatedTranId)) {
            return new WebhookResult(verified: false, eventId: $valId, eventType: 'ipn', reason: 'SSLCommerz transaction ID mismatch.');
        }

        // Read every field exclusively from SSLCommerz's server validation payload — never trust raw IPN form inputs.
        $validatedStatus = strtoupper(trim((string) $validation->json('status', '')));
        $rawPaymentId = $validation->json('value_a');
        $paymentId = is_numeric($rawPaymentId) ? (int) $rawPaymentId : null;

        $orderNumber = is_string($validation->json('value_b')) && trim($validation->json('value_b')) !== ''
            ? trim($validation->json('value_b'))
            : null;

        // Pair currency_amount with currency_type when both exist (multi-currency USD/EUR orders);
        // otherwise pair amount with currency_type ?? currency (standard BDT settlements).
        $hasCurrencyAmount = is_numeric($validation->json('currency_amount'))
            && is_string($validation->json('currency_type'))
            && trim($validation->json('currency_type')) !== '';

        if ($hasCurrencyAmount) {
            $verifiedAmountCents = (int) round(((float) $validation->json('currency_amount')) * 100);
            $verifiedCurrency = strtoupper(trim((string) $validation->json('currency_type')));
        } else {
            $verifiedAmountCents = is_numeric($validation->json('amount'))
                ? (int) round(((float) $validation->json('amount')) * 100)
                : null;
            $currencyValue = $validation->json('currency_type') ?? $validation->json('currency');
            $verifiedCurrency = is_string($currencyValue) && trim($currencyValue) !== ''
                ? strtoupper(trim($currencyValue))
                : null;
        }

        $action = match (true) {
            in_array($validatedStatus, ['VALID', 'VALIDATED'], true) => 'succeed',
            $validatedStatus === 'CANCELLED' => 'cancel',
            in_array($validatedStatus, ['FAILED', 'INVALID_TRANSACTION'], true) => 'fail',
            default => 'ignore',
        };

        $bankTranId = is_string($validation->json('bank_tran_id')) && $validation->json('bank_tran_id') !== ''
            ? $validation->json('bank_tran_id')
            : null;

        return new WebhookResult(
            verified: true,
            eventId: $valId,
            eventType: 'sslcommerz.'.$validatedStatus,
            action: $action,
            providerReference: $bankTranId ?? $valId,
            paymentId: $paymentId,
            verifiedAmountCents: $verifiedAmountCents,
            verifiedCurrency: $verifiedCurrency,
            verifiedOrderNumber: $orderNumber,
            meta: array_filter([
                'sslcommerz_val_id' => $valId,
                'sslcommerz_tran_id' => $validatedTranId,
                'sslcommerz_bank_tran_id' => $bankTranId,
            ], fn (mixed $v): bool => $v !== null),
            verifiedIdempotencyKey: $validatedTranId,
        );
    }

    public function refund(Payment $payment, PaymentGateway $gateway, string $reason): RefundResult
    {
        $storeId = $gateway->publicValue('store_id');
        $storePassword = $gateway->secret('store_password');
        $bankTranId = is_string($payment->meta['sslcommerz_bank_tran_id'] ?? null)
            ? $payment->meta['sslcommerz_bank_tran_id']
            : $payment->provider_reference;

        if ($storeId === null || $storePassword === null || $bankTranId === null || $bankTranId === '') {
            return new RefundResult(succeeded: false, message: 'SSLCommerz credentials or bank_tran_id missing.');
        }

        $response = Http::timeout(15)->get($this->baseUrl($gateway).'/validator/api/merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => $bankTranId,
            'refund_amount' => number_format($payment->amount_cents / 100, 2, '.', ''),
            'refund_remarks' => $reason,
            'store_id' => $storeId,
            'store_passwd' => $storePassword,
            'format' => 'json',
        ]);

        if (! $response->successful() || $response->json('status') !== 'success') {
            return new RefundResult(succeeded: false, message: (string) ($response->json('errorReason') ?? 'SSLCommerz refund failed.'));
        }

        return new RefundResult(
            succeeded: true,
            providerReference: is_string($response->json('refund_ref_id')) ? $response->json('refund_ref_id') : $bankTranId,
            message: 'Refund queued with SSLCommerz.',
        );
    }

    /**
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array
    {
        $errors = [];

        if ($gateway->publicValue('store_id') === null) {
            $errors[] = 'Missing SSLCommerz Store ID.';
        }

        if (! $gateway->hasSecret('store_password')) {
            $errors[] = 'Missing SSLCommerz Store Password.';
        }

        return $errors;
    }

    private function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->isLiveMode()
            ? 'https://securepay.sslcommerz.com'
            : 'https://sandbox.sslcommerz.com';
    }
}
