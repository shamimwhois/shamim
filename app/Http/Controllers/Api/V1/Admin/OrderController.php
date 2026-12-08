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
use App\Services\AuditLogger;
use App\Support\ApiPresenter;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));
        $gateway = trim((string) $request->query('gateway', ''));
        $search = trim((string) $request->query('q', ''));

        $query = Order::query()
            ->with(['buyer', 'items', 'payments', 'entitlements.product'])
            ->latest();

        if ($status !== '' && OrderStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        if ($gateway !== '') {
            $query->where('gateway_driver', $gateway);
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

    public function exportCsv(Request $request): StreamedResponse
    {
        $status = trim((string) $request->query('status', ''));
        $gateway = trim((string) $request->query('gateway', ''));

        $orders = Order::query()
            ->when($status !== '' && OrderStatus::tryFrom($status) !== null, fn ($q) => $q->where('status', $status))
            ->when($gateway !== '', fn ($q) => $q->where('gateway_driver', $gateway))
            ->latest()
            ->limit(2000)
            ->get();

        $filename = 'orders-export-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(static function () use ($orders): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['Order #', 'Invoice #', 'Buyer Name', 'Buyer Email', 'Status', 'Gateway', 'Currency', 'Total', 'Paid At', 'Created At']);

            $csvSafe = static function (?string $v): string {
                $val = (string) ($v ?? '');

                return preg_match('/^[=+\-@\t\r]/', $val) === 1 ? "'".$val : $val;
            };

            foreach ($orders as $order) {
                fputcsv($out, [
                    $csvSafe($order->order_number),
                    $csvSafe($order->invoice_number),
                    $csvSafe($order->billing_name),
                    $csvSafe($order->billing_email),
                    $order->status->value,
                    $csvSafe($order->gateway_driver ?? 'free'),
                    $order->currency,
                    number_format($order->total_cents / 100, 2, '.', ''),
                    $order->paid_at?->toIso8601String() ?? '',
                    $order->created_at?->toIso8601String() ?? '',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function verifyManual(Request $request, Order $order, FulfillOrder $fulfillOrder, AuditLogger $audit): JsonResponse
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
        $audit->record($actor, 'order.manual_verified', 'Order', $order->order_number, ['status' => 'processing'], ['status' => 'paid'], $request);

        return response()->json([
            'message' => 'Manual transfer verified and licenses fulfilled.',
            'order' => ApiPresenter::order($fulfilled),
        ]);
    }

    public function refund(Request $request, Order $order, RefundOrder $refundOrder, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array{reason?: string|null} $validated */
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:240'],
        ]);

        $reason = $validated['reason'] ?? 'Refund processed by administrator';
        $updated = $refundOrder->handle($order, $actor, $reason)
            ->load(['buyer', 'items', 'payments', 'entitlements.product']);

        $audit->record($actor, 'order.refunded', 'Order', $order->order_number, null, ['reason' => $reason], $request);

        return response()->json([
            'message' => 'Order refunded and licenses revoked.',
            'order' => ApiPresenter::order($updated),
        ]);
    }

    public function cancel(Request $request, Order $order, CancelOrder $cancelOrder, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::Failed, OrderStatus::Processing], true)) {
            return response()->json([
                'message' => "Order in {$order->status->label()} state cannot be cancelled.",
            ], 422);
        }

        /** @var array{reason?: string|null} $validated */
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:240'],
        ]);

        $reason = $validated['reason'] ?? 'Cancelled by administrator';
        $updated = $cancelOrder->handle($order, $reason, allowProcessing: true)
            ->load(['buyer', 'items', 'payments', 'entitlements.product']);

        $audit->record($actor, 'order.cancelled', 'Order', $order->order_number, null, ['reason' => $reason], $request);

        return response()->json([
            'message' => 'Order cancelled.',
            'order' => ApiPresenter::order($updated),
        ]);
    }
}
