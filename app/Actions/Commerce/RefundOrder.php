<?php

namespace App\Actions\Commerce;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\ContentCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RefundOrder
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
    ) {}

    /**
     * Refund a paid order through its gateway driver and revoke granted entitlements.
     *
     * Uses an atomic per-order lock to prevent concurrent double-refund API calls.
     */
    public function handle(Order $order, User $actor, string $reason = 'Refund requested by customer'): Order
    {
        $lock = Cache::lock('commerce:refund:'.$order->id, 30);

        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'order' => __('A refund for this order is already in progress.'),
            ]);
        }

        try {
            $freshOrder = Order::query()->whereKey($order->id)->firstOrFail();

            if (! $freshOrder->status->isRefundable()) {
                throw ValidationException::withMessages([
                    'order' => __('Only paid orders can be refunded.'),
                ]);
            }

            $payment = $freshOrder->payments()
                ->where('status', PaymentStatus::Succeeded->value)
                ->first();

            $refundMessage = 'Order refunded.';

            if ($payment !== null && $payment->amount_cents > 0 && $payment->gateway_driver !== 'free') {
                $payment->setRelation('order', $freshOrder);

                $gateway = PaymentGateway::query()
                    ->where('driver', $payment->gateway_driver)
                    ->first();

                if ($gateway === null || ! $this->gateways->hasDriver($gateway->driver)) {
                    throw ValidationException::withMessages([
                        'refund' => __('The payment gateway driver is unavailable to process this refund.'),
                    ]);
                }

                $driver = $this->gateways->driver($gateway->driver);
                $result = $driver->refund($payment, $gateway, $reason);

                if (! $result->succeeded) {
                    throw ValidationException::withMessages([
                        'refund' => $result->message ?? __('The payment gateway refused the refund.'),
                    ]);
                }

                $refundMessage = $result->message ?? $refundMessage;
            }

            return DB::transaction(function () use ($freshOrder, $payment, $actor, $reason, $refundMessage): Order {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()->whereKey($freshOrder->id)->lockForUpdate()->firstOrFail();
                $now = now();

                if ($payment !== null) {
                    $payment->forceFill([
                        'status' => PaymentStatus::Refunded,
                        'refunded_at' => $now,
                        'meta' => array_merge($payment->meta ?? [], [
                            'refund_reason' => $reason,
                            'refund_message' => $refundMessage,
                            'refunded_by' => $actor->id,
                        ]),
                    ])->save();
                }

                $lockedOrder->forceFill([
                    'status' => OrderStatus::Refunded,
                    'refunded_at' => $now,
                ])->save();

                Entitlement::query()
                    ->where('order_id', $lockedOrder->id)
                    ->update([
                        'status' => Entitlement::STATUS_REVOKED,
                        'revoked_at' => $now,
                        'revocation_reason' => 'Refunded: '.$reason,
                    ]);

                Log::info('commerce.order_refunded', [
                    'order_id' => $lockedOrder->id,
                    'order_number' => $lockedOrder->order_number,
                    'actor_id' => $actor->id,
                    'reason' => $reason,
                ]);

                ContentCache::flush();

                return $lockedOrder->refresh();
            });
        } finally {
            $lock->release();
        }
    }
}
