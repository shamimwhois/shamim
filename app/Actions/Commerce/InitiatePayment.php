<?php

namespace App\Actions\Commerce;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentInitiationResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InitiatePayment
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly FulfillOrder $fulfillOrder,
    ) {}

    /**
     * Initiate a payment attempt against an enabled, fully configured gateway
     * for a payable order.
     *
     * @param  array<string, mixed>  $input
     * @return array{payment: Payment, result: PaymentInitiationResult}
     */
    public function handle(Order $order, string $gatewayDriver, array $input = []): array
    {
        $rateKey = 'commerce:initiate-payment:'.$order->user_id;

        if (RateLimiter::tooManyAttempts($rateKey, 15)) {
            throw ValidationException::withMessages([
                'gateway' => __('Too many payment attempts in a short period. Please wait a minute and try again.'),
            ]);
        }

        RateLimiter::hit($rateKey, 60);

        $order->loadMissing('items');

        if ($order->total_cents === 0) {
            $payment = DB::transaction(function () use ($order): Payment {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($lockedOrder->isPaid()) {
                    $existing = $lockedOrder->payments()->where('status', PaymentStatus::Succeeded->value)->first();

                    if ($existing !== null) {
                        return $existing;
                    }
                }

                if (! $lockedOrder->isPayable()) {
                    throw ValidationException::withMessages([
                        'gateway' => __('This order is no longer eligible for payment.'),
                    ]);
                }

                $payment = new Payment;
                $payment->forceFill([
                    'order_id' => $lockedOrder->id,
                    'gateway_driver' => 'free',
                    'mode' => 'live',
                    'status' => PaymentStatus::Succeeded,
                    'amount_cents' => 0,
                    'currency' => $lockedOrder->currency,
                    'idempotency_key' => 'free_'.$lockedOrder->order_number.'_'.Str::lower(Str::random(10)),
                    'paid_at' => now(),
                ])->save();

                $this->fulfillOrder->handle($lockedOrder, $payment);

                return $payment->refresh();
            });

            return [
                'payment' => $payment,
                'result' => new PaymentInitiationResult(status: 'paid', message: 'Free order completed.'),
            ];
        }

        $gateway = PaymentGateway::query()
            ->where('driver', $gatewayDriver)
            ->where('is_enabled', true)
            ->first();

        if ($gateway === null || ! $this->gateways->isReady($gateway)) {
            throw ValidationException::withMessages([
                'gateway' => __('The selected payment method is not currently configured or available.'),
            ]);
        }

        if (! $gateway->supportsCurrency($order->currency)) {
            throw ValidationException::withMessages([
                'gateway' => __('The selected payment method does not support :currency.', ['currency' => $order->currency]),
            ]);
        }

        $payment = DB::transaction(function () use ($order, $gateway, $input): Payment {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->with('items')->firstOrFail();

            if (! $lockedOrder->isPayable()) {
                throw ValidationException::withMessages([
                    'gateway' => __('This order is no longer eligible for payment.'),
                ]);
            }

            // M2: Block paying a duplicate pending order for products the buyer already actively owns.
            $itemProductIds = $lockedOrder->items->pluck('product_id')->all();
            if ($itemProductIds !== []) {
                $ownedCount = Entitlement::query()
                    ->where('user_id', $lockedOrder->user_id)
                    ->active()
                    ->whereIn('product_id', $itemProductIds)
                    ->count();

                if ($ownedCount > 0) {
                    throw ValidationException::withMessages([
                        'gateway' => __('You already own one or more packages in this order. Access your license in Library & Orders.'),
                    ]);
                }
            }

            $payment = new Payment;
            $payment->forceFill([
                'order_id' => $lockedOrder->id,
                'gateway_driver' => $gateway->driver,
                'mode' => $gateway->mode,
                'status' => PaymentStatus::Initiated,
                'amount_cents' => $lockedOrder->total_cents,
                'currency' => $lockedOrder->currency,
                'idempotency_key' => 'pay_'.$lockedOrder->id.'_'.Str::lower(Str::random(16)),
                'manual_reference' => is_string($input['manual_reference'] ?? null) ? trim($input['manual_reference']) : null,
                'manual_sender' => is_string($input['manual_sender'] ?? null) ? trim($input['manual_sender']) : null,
            ])->save();

            $lockedOrder->forceFill(['gateway_driver' => $gateway->driver])->save();

            return $payment;
        });

        $driver = $this->gateways->driver($gateway->driver);
        $result = $driver->initiate($order, $payment, $gateway, $input);

        if ($result->status === 'failed') {
            $payment->forceFill([
                'status' => PaymentStatus::Failed,
                'failure_reason' => $result->message ?? 'Gateway rejected initiation.',
            ])->save();

            return ['payment' => $payment, 'result' => $result];
        }

        if ($result->status === 'pending_review') {
            DB::transaction(function () use ($order, $payment, $result): void {
                $payment->forceFill([
                    'status' => PaymentStatus::PendingReview,
                    'provider_reference' => $result->providerReference,
                    'meta' => $result->meta,
                ])->save();

                $order->forceFill([
                    'status' => OrderStatus::Processing,
                ])->save();
            });

            return ['payment' => $payment->refresh(), 'result' => $result];
        }

        if ($result->status === 'paid') {
            $payment->forceFill([
                'provider_reference' => $result->providerReference,
                'meta' => $result->meta,
            ])->save();
            $this->fulfillOrder->handle($order, $payment);

            return ['payment' => $payment->refresh(), 'result' => $result];
        }

        $payment->forceFill([
            'provider_reference' => $result->providerReference,
            'meta' => $result->meta,
        ])->save();

        return ['payment' => $payment->refresh(), 'result' => $result];
    }
}
