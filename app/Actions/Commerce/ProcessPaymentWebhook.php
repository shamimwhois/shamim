<?php

namespace App\Actions\Commerce;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\WebhookProcessingOutcome;
use App\Services\Payments\WebhookResult;
use App\Support\ContentCache;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessPaymentWebhook
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly FulfillOrder $fulfillOrder,
    ) {}

    /**
     * Cryptographically verify, deduplicate, validate payment/order binding and
     * amount/currency invariants, and settle an inbound payment webhook or callback.
     */
    public function handle(Request $request, string $driver): WebhookProcessingOutcome
    {
        if (! $this->gateways->hasDriver($driver)) {
            return new WebhookProcessingOutcome(
                httpStatus: 404,
                status: 'unknown_gateway',
                message: 'Unknown payment gateway.',
            );
        }

        $gateway = PaymentGateway::query()->where('driver', $driver)->first();

        if ($gateway === null) {
            return new WebhookProcessingOutcome(
                httpStatus: 404,
                status: 'unknown_gateway',
                message: 'Unknown payment gateway.',
            );
        }

        if (! $gateway->is_enabled || ! $this->gateways->isReady($gateway)) {
            Log::warning('commerce.webhook_gateway_not_ready', [
                'driver' => $driver,
                'is_enabled' => $gateway->is_enabled,
                'ip' => $request->ip(),
            ]);

            return new WebhookProcessingOutcome(
                httpStatus: 403,
                status: 'gateway_unavailable',
                message: 'Payment gateway is disabled or not configured.',
            );
        }

        $result = $this->gateways->driver($driver)->verifyWebhook($request, $gateway);

        if (! $result->verified) {
            Log::warning('commerce.webhook_rejected', [
                'driver' => $driver,
                'reason' => $result->reason,
                'ip' => $request->ip(),
            ]);

            return new WebhookProcessingOutcome(
                httpStatus: 400,
                status: 'verification_failed',
                message: $result->reason ?? 'Webhook verification failed.',
            );
        }

        $payment = $this->resolvePayment($driver, $result);

        if ($result->action === 'ignore') {
            $payment?->loadMissing('order');

            return new WebhookProcessingOutcome(
                httpStatus: 200,
                status: 'ignored',
                eventId: $result->eventId,
                action: $result->action,
                payment: $payment,
                order: $payment?->order,
            );
        }

        if ($result->eventId !== '') {
            $existingEvent = PaymentEvent::query()
                ->where('gateway_driver', $driver)
                ->where('event_id', $result->eventId)
                ->first();

            if ($existingEvent !== null) {
                $payment?->loadMissing('order');

                if ($existingEvent->status === 'rejected_mismatch') {
                    return new WebhookProcessingOutcome(
                        httpStatus: 400,
                        status: 'integrity_mismatch',
                        message: 'Event was previously rejected due to an integrity mismatch.',
                        eventId: $result->eventId,
                        action: $result->action,
                        payment: $payment,
                        order: $payment?->order,
                    );
                }

                return new WebhookProcessingOutcome(
                    httpStatus: 200,
                    status: 'duplicate_ignored',
                    eventId: $result->eventId,
                    action: $result->action,
                    payment: $payment,
                    order: $payment?->order,
                );
            }
        }

        $rawContent = (string) $request->getContent();
        $payloadHashSource = $rawContent !== '' ? $rawContent : $request->fullUrl();
        $eventId = $result->eventId !== '' ? $result->eventId : sha1($payloadHashSource.microtime(true));

        $event = new PaymentEvent;

        try {
            $event->forceFill([
                'payment_id' => $payment?->id,
                'gateway_driver' => $driver,
                'event_id' => $eventId,
                'event_type' => $result->eventType,
                'payload_hash' => hash('sha256', $payloadHashSource),
                'status' => $payment !== null ? 'processed' : 'ignored',
                'processed_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            $payment?->loadMissing('order');

            return new WebhookProcessingOutcome(
                httpStatus: 200,
                status: 'duplicate_ignored',
                eventId: $eventId,
                action: $result->action,
                payment: $payment,
                order: $payment?->order,
            );
        }

        if ($payment === null) {
            return new WebhookProcessingOutcome(
                httpStatus: 202,
                status: 'payment_not_found',
                message: 'No matching payment record found for this event.',
                eventId: $event->event_id,
                action: $result->action,
            );
        }

        $payment->loadMissing('order');

        // Enforce strict payment-to-order binding across ALL actions (succeed, fail, cancel, refund).
        $bindingMismatch = $this->validatePaymentBinding($payment, $result);

        if ($bindingMismatch !== null) {
            Log::critical('commerce.webhook_binding_mismatch', [
                'driver' => $driver,
                'payment_id' => $payment->id,
                'order_number' => $payment->order->order_number,
                'invoice_number' => $payment->order->invoice_number,
                'event_id' => $event->event_id,
                'reason' => $bindingMismatch,
            ]);

            $event->forceFill(['status' => 'rejected_mismatch'])->save();

            return new WebhookProcessingOutcome(
                httpStatus: 400,
                status: 'integrity_mismatch',
                message: $bindingMismatch,
                eventId: $event->event_id,
                action: $result->action,
                payment: $payment,
                order: $payment->order,
            );
        }

        if ($result->action === 'succeed') {
            $mismatchReason = $this->validateSettlementIntegrity($payment, $result);

            if ($mismatchReason !== null) {
                Log::critical('commerce.webhook_integrity_mismatch', [
                    'driver' => $driver,
                    'payment_id' => $payment->id,
                    'order_number' => $payment->order->order_number,
                    'expected_amount_cents' => $payment->amount_cents,
                    'verified_amount_cents' => $result->verifiedAmountCents,
                    'expected_currency' => $payment->currency,
                    'verified_currency' => $result->verifiedCurrency,
                    'verified_order_number' => $result->verifiedOrderNumber,
                    'event_id' => $event->event_id,
                    'reason' => $mismatchReason,
                ]);

                $event->forceFill(['status' => 'rejected_mismatch'])->save();

                return new WebhookProcessingOutcome(
                    httpStatus: 400,
                    status: 'integrity_mismatch',
                    message: $mismatchReason,
                    eventId: $event->event_id,
                    action: $result->action,
                    payment: $payment,
                    order: $payment->order,
                );
            }

            $updates = [];

            if ($result->providerReference !== null && $result->providerReference !== '') {
                $updates['provider_reference'] = $result->providerReference;
            }

            if ($result->meta !== []) {
                $updates['meta'] = array_merge($payment->meta ?? [], $result->meta);
            }

            if ($updates !== []) {
                $payment->forceFill($updates)->save();
            }

            try {
                $order = $this->fulfillOrder->handle($payment->order, $payment);
            } catch (DomainException $e) {
                Log::critical('commerce.webhook_settlement_blocked', [
                    'driver' => $driver,
                    'payment_id' => $payment->id,
                    'order_number' => $payment->order->order_number,
                    'order_status' => $payment->order->status->value,
                    'reason' => $e->getMessage(),
                ]);

                $event->forceFill(['status' => 'rejected_terminal_order'])->save();

                return new WebhookProcessingOutcome(
                    httpStatus: 409,
                    status: 'order_not_payable',
                    message: $e->getMessage(),
                    eventId: $event->event_id,
                    action: $result->action,
                    payment: $payment->refresh(),
                    order: $payment->order->refresh(),
                );
            }

            return new WebhookProcessingOutcome(
                httpStatus: 200,
                status: 'ok',
                eventId: $event->event_id,
                action: $result->action,
                payment: $payment->refresh(),
                order: $order,
            );
        }

        if ($result->action === 'fail') {
            DB::transaction(function () use ($payment, $result): void {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
                /** @var Payment $lockedPayment */
                $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if ($lockedPayment->status !== PaymentStatus::Succeeded && $lockedPayment->status !== PaymentStatus::Refunded) {
                    $lockedPayment->forceFill([
                        'status' => PaymentStatus::Failed,
                        'failure_reason' => $result->reason ?? 'Payment declined by gateway.',
                    ])->save();
                }

                if ($lockedOrder->status === OrderStatus::Pending || $lockedOrder->status === OrderStatus::Processing) {
                    $lockedOrder->forceFill(['status' => OrderStatus::Failed])->save();
                }
            });
        } elseif ($result->action === 'cancel') {
            DB::transaction(function () use ($payment, $result): void {
                /** @var Payment $lockedPayment */
                $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if ($lockedPayment->status !== PaymentStatus::Succeeded && $lockedPayment->status !== PaymentStatus::Refunded) {
                    $lockedPayment->forceFill([
                        'status' => PaymentStatus::Cancelled,
                        'failure_reason' => $result->reason ?? 'Checkout cancelled by customer.',
                    ])->save();
                }
            });
        } elseif ($result->action === 'refund') {
            DB::transaction(function () use ($payment): void {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
                /** @var Payment $lockedPayment */
                $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

                $now = now();
                $lockedPayment->forceFill([
                    'status' => PaymentStatus::Refunded,
                    'refunded_at' => $now,
                ])->save();

                $lockedOrder->forceFill([
                    'status' => OrderStatus::Refunded,
                    'refunded_at' => $now,
                ])->save();

                Entitlement::query()
                    ->where('order_id', $lockedOrder->id)
                    ->update([
                        'status' => Entitlement::STATUS_REVOKED,
                        'revoked_at' => $now,
                        'revocation_reason' => 'Refunded via gateway webhook',
                    ]);
            });

            ContentCache::flush();
        }

        return new WebhookProcessingOutcome(
            httpStatus: 200,
            status: 'ok',
            eventId: $event->event_id,
            action: $result->action,
            payment: $payment->refresh(),
            order: $payment->order->refresh(),
        );
    }

    private function validatePaymentBinding(Payment $payment, WebhookResult $result): ?string
    {
        if ($result->verifiedIdempotencyKey !== null && ! hash_equals($payment->idempotency_key, $result->verifiedIdempotencyKey)) {
            return 'Verified transaction key does not match this payment.';
        }

        if ($result->expectedProviderReference !== null && $result->expectedProviderReference !== '') {
            $matchesRef = is_string($payment->provider_reference)
                && hash_equals($payment->provider_reference, $result->expectedProviderReference);
            $matchesBkashMeta = is_string($payment->meta['bkash_payment_id'] ?? null)
                && hash_equals($payment->meta['bkash_payment_id'], $result->expectedProviderReference);
            $matchesNagadMeta = is_string($payment->meta['nagad_payment_ref_id'] ?? null)
                && hash_equals($payment->meta['nagad_payment_ref_id'], $result->expectedProviderReference);

            if (! $matchesRef && ! $matchesBkashMeta && ! $matchesNagadMeta) {
                return 'Verified provider reference does not match this payment.';
            }
        }

        if ($result->verifiedOrderNumber !== null && $result->verifiedOrderNumber !== $payment->order->order_number) {
            return 'Verified order reference does not match this payment.';
        }

        if ($result->verifiedInvoiceNumber !== null && $result->verifiedInvoiceNumber !== $payment->order->invoice_number) {
            return 'Verified invoice number does not match this payment.';
        }

        return null;
    }

    private function validateSettlementIntegrity(Payment $payment, WebhookResult $result): ?string
    {
        if ($result->verifiedAmountCents === null || $result->verifiedAmountCents !== $payment->amount_cents) {
            return 'Verified payment amount does not match the order total.';
        }

        if ($result->verifiedCurrency === null || strtoupper($result->verifiedCurrency) !== strtoupper($payment->currency)) {
            return 'Verified payment currency does not match the order currency.';
        }

        return null;
    }

    private function resolvePayment(string $driver, WebhookResult $result): ?Payment
    {
        if ($result->verifiedIdempotencyKey !== null && $result->verifiedIdempotencyKey !== '') {
            $found = Payment::query()
                ->where('gateway_driver', $driver)
                ->where('idempotency_key', $result->verifiedIdempotencyKey)
                ->first();

            if ($found !== null) {
                return $found;
            }
        }

        if ($result->expectedProviderReference !== null && $result->expectedProviderReference !== '') {
            $found = Payment::query()
                ->where('gateway_driver', $driver)
                ->where('provider_reference', $result->expectedProviderReference)
                ->latest('id')
                ->first();

            if ($found !== null) {
                return $found;
            }
        }

        if ($result->paymentId !== null) {
            $found = Payment::query()
                ->whereKey($result->paymentId)
                ->where('gateway_driver', $driver)
                ->first();

            if ($found !== null) {
                return $found;
            }
        }

        if ($result->providerReference !== null && $result->providerReference !== '') {
            $found = Payment::query()
                ->where('gateway_driver', $driver)
                ->where('provider_reference', $result->providerReference)
                ->latest('id')
                ->first();

            if ($found !== null) {
                return $found;
            }
        }

        if ($result->verifiedOrderNumber !== null && $result->verifiedOrderNumber !== '') {
            $order = Order::query()
                ->where('order_number', $result->verifiedOrderNumber)
                ->first();

            if ($order !== null) {
                return Payment::query()
                    ->where('order_id', $order->id)
                    ->where('gateway_driver', $driver)
                    ->latest('id')
                    ->first();
            }
        }

        return null;
    }
}
