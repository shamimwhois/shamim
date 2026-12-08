<?php

namespace App\Actions\Commerce;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\CartItem;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Services\NotificationCenterService;
use App\Support\ContentCache;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FulfillOrder
{
    /**
     * Idempotently settle a payable order, mint customer entitlements & license keys,
     * and increment product sales counts inside a row-locked transaction.
     *
     * Refuses to resurrect Cancelled, Refunded, or expired orders.
     */
    public function handle(Order $order, ?Payment $payment = null, ?int $verifiedByUserId = null): Order
    {
        return DB::transaction(function () use ($order, $payment, $verifiedByUserId): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->with('items')
                ->firstOrFail();

            if ($lockedOrder->isPaid()) {
                return $lockedOrder;
            }

            if (in_array($lockedOrder->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true)) {
                throw new DomainException('Cannot fulfill a '.$lockedOrder->status->value.' order.');
            }

            if ($lockedOrder->expires_at !== null && $lockedOrder->expires_at->isPast() && $verifiedByUserId === null) {
                throw new DomainException('Cannot automatically fulfill an expired order.');
            }

            $now = now();

            if ($payment !== null) {
                /** @var Payment $lockedPayment */
                $lockedPayment = Payment::query()
                    ->whereKey($payment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedPayment->forceFill([
                    'status' => PaymentStatus::Succeeded,
                    'paid_at' => $lockedPayment->paid_at ?? $now,
                    'verified_by' => $verifiedByUserId ?? $lockedPayment->verified_by,
                ])->save();
            }

            $lockedOrder->forceFill([
                'status' => OrderStatus::Paid,
                'paid_at' => $lockedOrder->paid_at ?? $now,
            ])->save();

            $productIds = [];

            foreach ($lockedOrder->items as $item) {
                $productIds[] = $item->product_id;

                $entitlement = Entitlement::query()
                    ->where('user_id', $lockedOrder->user_id)
                    ->where('product_id', $item->product_id)
                    ->first() ?? new Entitlement;

                $entitlement->forceFill([
                    'user_id' => $lockedOrder->user_id,
                    'product_id' => $item->product_id,
                    'order_id' => $lockedOrder->id,
                    'license_key' => $entitlement->exists ? $entitlement->license_key : $this->generateLicenseKey(),
                    'license_type' => $item->license_type,
                    'status' => Entitlement::STATUS_ACTIVE,
                    'revoked_at' => null,
                    'revocation_reason' => null,
                ])->save();

                Product::query()
                    ->whereKey($item->product_id)
                    ->increment('sales_count');
            }

            if ($productIds !== []) {
                CartItem::query()
                    ->where('user_id', $lockedOrder->user_id)
                    ->whereIn('product_id', $productIds)
                    ->delete();
            }

            Log::info('commerce.order_fulfilled', [
                'order_id' => $lockedOrder->id,
                'order_number' => $lockedOrder->order_number,
                'invoice_number' => $lockedOrder->invoice_number,
                'total_cents' => $lockedOrder->total_cents,
                'currency' => $lockedOrder->currency,
                'verified_by' => $verifiedByUserId,
            ]);

            ContentCache::flush();

            $fulfilled = $lockedOrder->refresh();
            app(NotificationCenterService::class)->onOrderFulfilled($fulfilled);

            return $fulfilled;
        });
    }

    private function generateLicenseKey(): string
    {
        do {
            $candidate = sprintf(
                'DEVF-%s-%s-%s',
                strtoupper(Str::random(4)),
                strtoupper(Str::random(4)),
                strtoupper(Str::random(4)),
            );
        } while (Entitlement::query()->where('license_key', $candidate)->exists());

        return $candidate;
    }
}
