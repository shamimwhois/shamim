<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Commerce\CancelOrder;
use App\Actions\Commerce\FulfillOrder;
use App\Actions\Commerce\RefundOrder;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\ApiPresenter;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));

        $query = Order::query()
            ->with(['buyer', 'items', 'payments', 'entitlements.product'])
            ->latest();

        if ($status !== '' && OrderStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            SqlLike::whereContains($query, ['order_number', 'invoice_number', 'billing_name', 'billing_email'], $search);
        }

        $paginator = $query->paginate(20);

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (Order $o): array => ApiPresenter::order($o))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function verifyManual(Request $request, Order $order, FulfillOrder $fulfillOrder): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($order->isPaid()) {
            return response()->json(['message' => 'Order is already paid.'], 422);
        }

        $payment = $order->payments()
            ->where('gateway_driver', 'manual')
            ->where('status', PaymentStatus::PendingReview->value)
            ->latest()
            ->first();

        if (! $payment instanceof Payment) {
            return response()->json(['message' => 'No manual bank/MFS transfer awaiting verification for this order.'], 422);
        }

        $fulfilled = $fulfillOrder->handle($order, $payment, $actor->id)->load(['buyer', 'items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => 'Manual transfer verified and licenses fulfilled.',
            'order' => ApiPresenter::order($fulfilled),
        ]);
    }

    public function refund(Request $request, Order $order, RefundOrder $refundOrder): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array{reason?: string|null} $validated */
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:240'],
        ]);

        $updated = $refundOrder->handle($order, $actor, $validated['reason'] ?? 'Refund processed by administrator')
            ->load(['buyer', 'items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => 'Order refunded and licenses revoked.',
            'order' => ApiPresenter::order($updated),
        ]);
    }

    public function cancel(Request $request, Order $order, CancelOrder $cancelOrder): JsonResponse
    {
        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::Failed, OrderStatus::Processing], true)) {
            return response()->json([
                'message' => "Order in {$order->status->label()} state cannot be cancelled.",
            ], 422);
        }

        /** @var array{reason?: string|null} $validated */
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:240'],
        ]);

        $updated = $cancelOrder->handle($order, $validated['reason'] ?? 'Cancelled by administrator', allowProcessing: true)
            ->load(['buyer', 'items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => 'Order cancelled.',
            'order' => ApiPresenter::order($updated),
        ]);
    }
}
