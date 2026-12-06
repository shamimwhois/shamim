<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactInquiry;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\SiteSettings;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

class OverviewController extends Controller
{
    public function __invoke(PaymentGatewayManager $gateways, SiteSettings $settings): JsonResponse
    {
        $usersByRole = User::query()
            ->toBase()
            ->selectRaw('role, count(*) as aggregate')
            ->groupBy('role')
            ->pluck('aggregate', 'role')
            ->map(static fn (mixed $v): int => (int) $v)
            ->all();

        /** @var object{total_orders: int|string|null, paid_revenue_cents: int|string|null, pending_orders: int|string|null}|null $orderStats */
        $orderStats = Order::query()
            ->toBase()
            ->selectRaw('count(*) as total_orders')
            ->selectRaw('sum(case when status = ? then total_cents else 0 end) as paid_revenue_cents', [OrderStatus::Paid->value])
            ->selectRaw('sum(case when status in (?, ?) then 1 else 0 end) as pending_orders', [OrderStatus::Pending->value, OrderStatus::Processing->value])
            ->first();

        $paidRevenueCents = (int) ($orderStats->paid_revenue_cents ?? 0);
        $currency = $settings->defaultCurrency();

        $gatewayModels = PaymentGateway::query()->orderBy('sort_order')->get();
        $enabledReadyGateways = $gatewayModels->filter(fn (PaymentGateway $g): bool => $g->is_enabled && $gateways->isReady($g))->count();

        return response()->json([
            'metrics' => [
                'total_users' => array_sum($usersByRole),
                'users_by_role' => $usersByRole,
                'total_posts' => Post::query()->count(),
                'published_posts' => Post::query()->published()->count(),
                'total_products' => Product::query()->count(),
                'total_orders' => (int) ($orderStats->total_orders ?? 0),
                'pending_orders' => (int) ($orderStats->pending_orders ?? 0),
                'paid_revenue_cents' => $paidRevenueCents,
                'formatted_revenue' => Money::format($paidRevenueCents, $currency),
                'unread_inquiries' => ContactInquiry::query()->unread()->count(),
                'enabled_gateways' => $enabledReadyGateways,
                'total_gateways' => $gatewayModels->count(),
                'cv_downloads' => $settings->cvDownloadsCount(),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
            ],
        ]);
    }
}
