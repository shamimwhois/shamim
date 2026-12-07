<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\SiteSettings;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReportsController extends Controller
{
    public function revenue(Request $request, SiteSettings $settings): JsonResponse
    {
        $currency = $settings->defaultCurrency();
        $selectedMonth = is_string($request->query('month')) && preg_match('/^\d{4}-\d{2}$/', $request->query('month'))
            ? $request->query('month')
            : now()->format('Y-m');

        $start = now()->startOfMonth()->subMonths(11);
        $monthlyBuckets = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $start->copy()->addMonths($i);
            $key = $m->format('Y-m');
            $monthlyBuckets[$key] = [
                'month' => $key,
                'label' => $m->format('M Y'),
                'short_label' => $m->format('M'),
                'orders' => 0,
                'paid_orders' => 0,
                'revenue_cents' => 0,
                'formatted_revenue' => Money::format(0, $currency),
            ];
        }

        $orders = Order::query()
            ->where('created_at', '>=', $start)
            ->orderByDesc('created_at')
            ->get(['id', 'order_number', 'billing_name', 'billing_email', 'status', 'total_cents', 'currency', 'created_at']);

        $totalRevenue12m = 0;
        $totalPaid12m = 0;

        foreach ($orders as $order) {
            $key = $order->created_at?->format('Y-m');
            if ($key !== null && isset($monthlyBuckets[$key])) {
                $monthlyBuckets[$key]['orders']++;
                if ($order->status === OrderStatus::Paid) {
                    $monthlyBuckets[$key]['paid_orders']++;
                    $monthlyBuckets[$key]['revenue_cents'] += (int) $order->total_cents;
                    $totalRevenue12m += (int) $order->total_cents;
                    $totalPaid12m++;
                }
            }
        }

        foreach ($monthlyBuckets as $key => $bucket) {
            $monthlyBuckets[$key]['formatted_revenue'] = Money::format($bucket['revenue_cents'], $currency);
        }

        // Gateway breakdown over trailing 12 months
        $gatewayRows = Payment::query()
            ->where('status', PaymentStatus::Succeeded->value)
            ->where('created_at', '>=', $start)
            ->toBase()
            ->selectRaw('gateway_driver, COUNT(*) as paid_count, COALESCE(SUM(amount_cents), 0) as total_cents')
            ->groupBy('gateway_driver')
            ->orderByDesc('total_cents')
            ->get();

        $byGateway = [];
        foreach ($gatewayRows as $row) {
            $cents = (int) ($row->total_cents ?? 0);
            $byGateway[] = [
                'driver' => (string) ($row->gateway_driver ?? 'unknown'),
                'paid_count' => (int) ($row->paid_count ?? 0),
                'revenue_cents' => $cents,
                'formatted_revenue' => Money::format($cents, $currency),
            ];
        }

        // Top packages over trailing 12 months
        $packageRows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', OrderStatus::Paid->value)
            ->where('orders.created_at', '>=', $start)
            ->toBase()
            ->selectRaw('order_items.product_name, COUNT(*) as sales_count, COALESCE(SUM(order_items.line_total_cents), 0) as gross_cents')
            ->groupBy('order_items.product_name')
            ->orderByDesc('gross_cents')
            ->limit(6)
            ->get();

        $topPackages = [];
        foreach ($packageRows as $row) {
            $gross = (int) ($row->gross_cents ?? 0);
            $topPackages[] = [
                'product_name' => (string) ($row->product_name ?? 'Package'),
                'sales_count' => (int) ($row->sales_count ?? 0),
                'gross_cents' => $gross,
                'formatted_gross' => Money::format($gross, $currency),
            ];
        }

        // Selected month drilldown orders
        $monthCarbon = Carbon::createFromFormat('Y-m', $selectedMonth)?->startOfMonth() ?? now()->startOfMonth();
        $monthEnd = $monthCarbon->copy()->endOfMonth();

        $drilldownOrders = Order::query()
            ->whereBetween('created_at', [$monthCarbon, $monthEnd])
            ->latest('id')
            ->limit(25)
            ->get(['id', 'order_number', 'billing_name', 'billing_email', 'status', 'total_cents', 'currency', 'created_at'])
            ->map(static fn (Order $o): array => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'billing_name' => $o->billing_name,
                'billing_email' => $o->billing_email,
                'status' => $o->status->value,
                'status_label' => $o->status->label(),
                'formatted_total' => Money::format((int) $o->total_cents, $o->currency),
                'created_at' => $o->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $avgOrderCents = $totalPaid12m > 0 ? (int) round($totalRevenue12m / $totalPaid12m) : 0;

        return response()->json([
            'summary' => [
                'currency' => $currency,
                'total_revenue_12m_cents' => $totalRevenue12m,
                'formatted_total_revenue_12m' => Money::format($totalRevenue12m, $currency),
                'total_paid_orders_12m' => $totalPaid12m,
                'total_orders_12m' => $orders->count(),
                'formatted_avg_order' => Money::format($avgOrderCents, $currency),
            ],
            'monthly' => array_values($monthlyBuckets),
            'by_gateway' => $byGateway,
            'top_packages' => $topPackages,
            'selected_month' => $selectedMonth,
            'drilldown_orders' => $drilldownOrders,
        ]);
    }
}
