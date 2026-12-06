<?php

namespace App\Actions\Commerce;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CancelOrder
{
    public function handle(Order $order, string $reason = 'Cancelled by customer', bool $allowProcessing = false): Order
    {
        return DB::transaction(function () use ($order, $reason, $allowProcessing): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $cancellable = $allowProcessing
                ? [OrderStatus::Pending, OrderStatus::Failed, OrderStatus::Processing]
                : [OrderStatus::Pending, OrderStatus::Failed];

            if (! in_array($lockedOrder->status, $cancellable, true)) {
                return $lockedOrder;
            }

            $lockedOrder->payments()
                ->whereIn('status', [PaymentStatus::Initiated->value, PaymentStatus::PendingReview->value])
                ->update([
                    'status' => PaymentStatus::Cancelled->value,
                    'failure_reason' => $reason,
                ]);

            $lockedOrder->forceFill([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            Log::info('commerce.order_cancelled', [
                'order_id' => $lockedOrder->id,
                'order_number' => $lockedOrder->order_number,
                'reason' => $reason,
            ]);

            return $lockedOrder->refresh();
        });
    }
}
