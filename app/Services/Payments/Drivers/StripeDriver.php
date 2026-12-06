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
 * Stripe Checkout Sessions & Webhook driver (pure HTTP + HMAC-SHA256 verification).
 */
class StripeDriver implements PaymentGatewayDriver
{
    public function driver(): string
    {
        return 'stripe';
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

        $secretKey = (string) $gateway->secret('secret_key');
        $lineItems = [];

        foreach ($order->items as $index => $item) {
            $lineItems["line_items[{$index}][price_data][currency]"] = strtolower($order->currency);
            $lineItems["line_items[{$index}][price_data][product_data][name]"] = $item->product_name;
            $lineItems["line_items[{$index}][price_data][unit_amount]"] = $item->unit_price_cents;
            $lineItems["line_items[{$index}][quantity]"] = $item->quantity;
        }

        if ($order->tax_cents > 0) {
            $taxIndex = $order->items->count();
            $lineItems["line_items[{$taxIndex}][price_data][currency]"] = strtolower($order->currency);
            $lineItems["line_items[{$taxIndex}][price_data][product_data][name]"] = 'Tax ('.$order->taxRatePercent().')';
            $lineItems["line_items[{$taxIndex}][price_data][unit_amount]"] = $order->tax_cents;
            $lineItems["line_items[{$taxIndex}][quantity]"] = 1;
        }

        $response = Http::withToken($secretKey)
            ->asForm()
            ->withHeaders(['Idempotency-Key' => $payment->idempotency_key])
            ->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', array_merge([
                'mode' => 'payment',
                'client_reference_id' => $order->order_number,
                'customer_email' => $order->billing_email,
                'success_url' => route('orders.invoice', $order).'?checkout=success',
                'cancel_url' => route('checkout.order', $order).'?checkout=cancelled',
                'metadata[order_number]' => $order->order_number,
                'metadata[payment_id]' => (string) $payment->id,
                'payment_intent_data[metadata][order_number]' => $order->order_number,
                'payment_intent_data[metadata][payment_id]' => (string) $payment->id,
            ], $lineItems));

        if (! $response->successful()) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: (string) ($response->json('error.message') ?? 'Stripe checkout session creation failed.'),
            );
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $sessionId = is_string($body['id'] ?? null) ? $body['id'] : null;
        $checkoutUrl = is_string($body['url'] ?? null) ? $body['url'] : null;

        if ($checkoutUrl === null) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Stripe did not return a valid hosted checkout URL.',
            );
        }

        return new PaymentInitiationResult(
            status: 'redirect',
            redirectUrl: $checkoutUrl,
            providerReference: $sessionId,
            meta: ['stripe_session_id' => $sessionId],
        );
    }

    public function verifyWebhook(Request $request, PaymentGateway $gateway): WebhookResult
    {
        $webhookSecret = $gateway->secret('webhook_secret');
        $signatureHeader = (string) $request->header('Stripe-Signature', '');
        $payload = (string) $request->getContent();

        if ($webhookSecret === null || $signatureHeader === '' || $payload === '') {
            return new WebhookResult(verified: false, eventId: '', eventType: 'invalid', reason: 'Missing Stripe signature or secret.');
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            if ($pair[0] === 't' && ctype_digit($pair[1])) {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1' && $pair[1] !== '') {
                $signatures[] = $pair[1];
            }
        }

        if ($timestamp === null || $signatures === [] || abs(time() - $timestamp) > 300) {
            return new WebhookResult(verified: false, eventId: '', eventType: 'invalid', reason: 'Invalid or expired Stripe timestamp.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $webhookSecret);
        $valid = false;

        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                $valid = true;
                break;
            }
        }

        if (! $valid) {
            return new WebhookResult(verified: false, eventId: '', eventType: 'invalid', reason: 'Stripe HMAC signature mismatch.');
        }

        /** @var array<string, mixed>|null $event */
        $event = json_decode($payload, true);

        if (! is_array($event) || ! is_string($event['id'] ?? null) || ! is_string($event['type'] ?? null)) {
            return new WebhookResult(verified: false, eventId: '', eventType: 'invalid', reason: 'Malformed Stripe event payload.');
        }

        /** @var array<string, mixed> $object */
        $object = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];

        $paymentId = isset($metadata['payment_id']) && is_numeric($metadata['payment_id'])
            ? (int) $metadata['payment_id']
            : null;

        $orderNumber = is_string($object['client_reference_id'] ?? null) && $object['client_reference_id'] !== ''
            ? $object['client_reference_id']
            : (is_string($metadata['order_number'] ?? null) && $metadata['order_number'] !== '' ? $metadata['order_number'] : null);

        $objectId = is_string($object['id'] ?? null) && $object['id'] !== '' ? $object['id'] : null;
        $paymentIntentId = is_string($object['payment_intent'] ?? null) && $object['payment_intent'] !== ''
            ? $object['payment_intent']
            : null;

        $verifiedAmountCents = null;
        $verifiedCurrency = is_string($object['currency'] ?? null) && $object['currency'] !== ''
            ? strtoupper($object['currency'])
            : null;
        $providerRef = $objectId;
        $meta = [];

        if ($event['type'] === 'checkout.session.completed') {
            $paymentStatus = strtolower((string) ($object['payment_status'] ?? ''));
            $action = $paymentStatus === 'paid' ? 'succeed' : 'ignore';
            $verifiedAmountCents = is_numeric($object['amount_total'] ?? null) ? (int) $object['amount_total'] : null;
            $providerRef = $paymentIntentId ?? $objectId;
            $meta = array_filter([
                'stripe_session_id' => $objectId,
                'stripe_payment_intent' => $paymentIntentId,
            ], fn (mixed $v): bool => $v !== null);
        } elseif ($event['type'] === 'payment_intent.succeeded') {
            $action = 'succeed';
            $verifiedAmountCents = is_numeric($object['amount_received'] ?? null)
                ? (int) $object['amount_received']
                : (is_numeric($object['amount'] ?? null) ? (int) $object['amount'] : null);
            $meta = array_filter([
                'stripe_payment_intent' => $objectId,
            ], fn (mixed $v): bool => $v !== null);
        } elseif ($event['type'] === 'checkout.session.expired') {
            $action = 'cancel';
        } elseif ($event['type'] === 'payment_intent.payment_failed') {
            $action = 'fail';
        } elseif ($event['type'] === 'charge.refunded') {
            $amountTotal = is_numeric($object['amount'] ?? null) ? (int) $object['amount'] : 0;
            $amountRefunded = is_numeric($object['amount_refunded'] ?? null) ? (int) $object['amount_refunded'] : 0;
            $isFullyRefunded = ($object['refunded'] ?? null) === true
                || ($amountTotal > 0 && $amountRefunded >= $amountTotal)
                || ($amountTotal === 0 && ($object['refunded'] ?? null) !== false && $amountRefunded > 0);
            $action = $isFullyRefunded ? 'refund' : 'ignore';
            $providerRef = $paymentIntentId ?? $objectId;
        } else {
            $action = 'ignore';
        }

        return new WebhookResult(
            verified: true,
            eventId: $event['id'],
            eventType: $event['type'],
            action: $action,
            providerReference: $providerRef,
            paymentId: $paymentId,
            verifiedAmountCents: $verifiedAmountCents,
            verifiedCurrency: $verifiedCurrency,
            verifiedOrderNumber: $orderNumber,
            meta: $meta,
        );
    }

    public function refund(Payment $payment, PaymentGateway $gateway, string $reason): RefundResult
    {
        $secretKey = $gateway->secret('secret_key');

        if ($secretKey === null) {
            return new RefundResult(succeeded: false, message: 'Stripe secret key is missing.');
        }

        $paymentIntent = is_string($payment->meta['stripe_payment_intent'] ?? null)
            ? $payment->meta['stripe_payment_intent']
            : $payment->provider_reference;

        if ($paymentIntent === null || $paymentIntent === '') {
            return new RefundResult(succeeded: false, message: 'Missing Stripe payment_intent reference for refund.');
        }

        $payload = [
            'reason' => 'requested_by_customer',
            'metadata[note]' => $reason,
        ];

        if (str_starts_with($paymentIntent, 'ch_')) {
            $payload['charge'] = $paymentIntent;
        } else {
            $payload['payment_intent'] = $paymentIntent;
        }

        $response = Http::withToken($secretKey)
            ->asForm()
            ->withHeaders(['Idempotency-Key' => 'refund_'.$payment->idempotency_key])
            ->timeout(15)
            ->post('https://api.stripe.com/v1/refunds', $payload);

        if (! $response->successful()) {
            return new RefundResult(
                succeeded: false,
                message: (string) ($response->json('error.message') ?? 'Stripe refund API rejected the request.'),
            );
        }

        return new RefundResult(
            succeeded: true,
            providerReference: is_string($response->json('id')) ? $response->json('id') : $paymentIntent,
            message: 'Refund processed via Stripe.',
        );
    }

    /**
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array
    {
        $errors = [];

        $publishableKey = $gateway->publicValue('publishable_key');
        $secretKey = $gateway->secret('secret_key');
        $webhookSecret = $gateway->secret('webhook_secret');

        if ($publishableKey === null) {
            $errors[] = 'Missing Stripe publishable key.';
        } elseif ($gateway->isLiveMode() && ! str_starts_with($publishableKey, 'pk_live_')) {
            $errors[] = 'Live mode requires a pk_live_ Stripe publishable key.';
        } elseif (! $gateway->isLiveMode() && ! str_starts_with($publishableKey, 'pk_test_')) {
            $errors[] = 'Provider test mode requires a pk_test_ Stripe publishable key.';
        }

        if ($secretKey === null) {
            $errors[] = 'Missing Stripe secret key.';
        } elseif ($gateway->isLiveMode() && ! str_starts_with($secretKey, 'sk_live_')) {
            $errors[] = 'Live mode requires an sk_live_ Stripe secret key.';
        } elseif (! $gateway->isLiveMode() && ! str_starts_with($secretKey, 'sk_test_')) {
            $errors[] = 'Provider test mode requires an sk_test_ Stripe secret key.';
        }

        if ($webhookSecret === null) {
            $errors[] = 'Missing Stripe webhook signing secret.';
        } elseif (! str_starts_with($webhookSecret, 'whsec_')) {
            $errors[] = 'Stripe webhook signing secret must start with whsec_.';
        }

        return $errors;
    }
}
