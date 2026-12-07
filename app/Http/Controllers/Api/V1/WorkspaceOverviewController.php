<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\PostMetrics;
use App\Enums\AccountPermission;
use App\Enums\CommentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PostStatus;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\ContactInquiry;
use App\Models\CustomerReview;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\ApiPresenter;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Unified, permission-adaptive workspace hub combining Author, Buyer,
 * Seller Studio, Live Support Handoffs, Audit Trail, and Admin Governance telemetry.
 */
class WorkspaceOverviewController extends Controller
{
    public function __invoke(Request $request, SiteSettings $settings): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $canManageAllPosts = $user->hasPermission(AccountPermission::UpdateAnyPost);
        $canSellOrReview = $user->hasAnyPermission(
            AccountPermission::CreateProduct,
            AccountPermission::ManageAnyProduct,
            AccountPermission::ReviewProducts,
        );
        $canManageAllProducts = $user->hasAnyPermission(
            AccountPermission::ManageAnyProduct,
            AccountPermission::ReviewProducts,
        );
        $canViewPlatform = $user->hasAnyPermission(
            AccountPermission::AccessAdminPanel,
            AccountPermission::ViewAnySales,
            AccountPermission::ManageInquiries,
        );

        $postMetrics = $canManageAllPosts ? PostMetrics::forAll() : PostMetrics::forAuthor($user);
        $scopeAuthorId = $canManageAllPosts ? null : $user->id;

        $recentPosts = Post::query()
            ->cardColumns()
            ->when($scopeAuthorId !== null, fn ($q) => $q->where('user_id', $scopeAuthorId))
            ->with(['user', 'category', 'tags'])
            ->latest('updated_at')
            ->limit(5)
            ->get()
            ->map(fn (Post $post): array => ApiPresenter::postSummary($post))
            ->values()
            ->all();

        $pendingComments = $user->hasPermission(AccountPermission::ModerateComments)
            ? Comment::query()
                ->where('status', CommentStatus::Pending->value)
                ->with(['post', 'user'])
                ->latest()
                ->limit(5)
                ->get()
                ->map(fn (Comment $c): array => ApiPresenter::comment($c))
                ->values()
                ->all()
            : [];

        $buyerOrdersCount = Order::query()->where('user_id', $user->id)->count();
        $activeLicensesCount = Entitlement::query()->active()->where('user_id', $user->id)->count();

        $badges = [
            'pending_comments' => $user->hasPermission(AccountPermission::ModerateComments) ? $postMetrics->pendingComments : 0,
            'pending_reviews' => 0,
            'pending_review_products' => 0,
            'pending_manual_orders' => 0,
            'unread_inquiries' => 0,
            'pending_customer_reviews' => 0,
            'active_handoffs' => 0,
        ];

        $payload = [
            'personal' => [
                'metrics' => [
                    'total_posts' => $postMetrics->totalPosts,
                    'published_posts' => $postMetrics->publishedPosts,
                    'draft_posts' => $postMetrics->draftPosts,
                    'archived_posts' => $postMetrics->archivedPosts,
                    'total_views' => $postMetrics->totalViews,
                    'total_comments' => $postMetrics->totalComments,
                    'pending_comments' => $postMetrics->pendingComments,
                    'buyer_orders' => $buyerOrdersCount,
                    'active_licenses' => $activeLicensesCount,
                ],
                'recent_posts' => $recentPosts,
                'pending_comments' => $pendingComments,
            ],
            'commerce' => null,
            'platform' => null,
            'badges' => $badges,
        ];

        if ($canSellOrReview) {
            $scopeSellerId = $canManageAllProducts ? null : $user->id;

            /** @var object{total: int|string|null, published: int|string|null, pending_review: int|string|null}|null $productStats */
            $productStats = Product::query()
                ->when($scopeSellerId !== null, fn ($q) => $q->where('user_id', $scopeSellerId))
                ->toBase()
                ->selectRaw(
                    'COUNT(*) as total, SUM(CASE WHEN status = ? AND published_at IS NOT NULL THEN 1 ELSE 0 END) as published, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_review',
                    [ProductStatus::Published->value, ProductStatus::Submitted->value],
                )
                ->first();

            /** @var object{sales: int|string|null, gross: int|string|null, commission: int|string|null, net: int|string|null}|null $salesStats */
            $salesStats = OrderItem::query()
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('orders.status', OrderStatus::Paid->value)
                ->when($scopeSellerId !== null, fn ($q) => $q->where('order_items.seller_id', $scopeSellerId))
                ->toBase()
                ->selectRaw('COUNT(*) as sales, COALESCE(SUM(order_items.line_total_cents), 0) as gross, COALESCE(SUM(order_items.commission_cents), 0) as commission, COALESCE(SUM(order_items.seller_net_cents), 0) as net')
                ->first();

            $gross = (int) ($salesStats->gross ?? 0);
            $commission = (int) ($salesStats->commission ?? 0);
            $net = (int) ($salesStats->net ?? 0);
            $pendingReviews = (int) ($productStats->pending_review ?? 0);
            $badges['pending_reviews'] = $canManageAllProducts ? $pendingReviews : 0;
            $badges['pending_review_products'] = $canManageAllProducts ? $pendingReviews : 0;

            $recentProducts = Product::query()
                ->cardColumns()
                ->when($scopeSellerId !== null, fn ($q) => $q->where('user_id', $scopeSellerId))
                ->with(['category', 'seller'])
                ->latest('updated_at')
                ->limit(5)
                ->get()
                ->map(fn (Product $p): array => ApiPresenter::productSummary($p, includeSellerFields: true))
                ->values()
                ->all();

            $payload['commerce'] = [
                'scope' => $canManageAllProducts ? 'platform' : 'seller',
                'metrics' => [
                    'total_products' => (int) ($productStats->total ?? 0),
                    'published_products' => (int) ($productStats->published ?? 0),
                    'pending_review_products' => $pendingReviews,
                    'total_sales' => (int) ($salesStats->sales ?? 0),
                    'gross_cents' => $gross,
                    'formatted_gross' => Money::format($gross),
                    'commission_cents' => $commission,
                    'formatted_commission' => Money::format($commission),
                    'net_cents' => $net,
                    'formatted_net' => Money::format($net),
                ],
                'recent_products' => $recentProducts,
            ];
        }

        if ($canViewPlatform) {
            /** @var object{total_orders: int|string|null, paid_orders: int|string|null, paid_revenue: int|string|null}|null $orderSummary */
            $orderSummary = Order::query()
                ->toBase()
                ->selectRaw(
                    'COUNT(*) as total_orders, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid_orders, COALESCE(SUM(CASE WHEN status = ? THEN total_cents ELSE 0 END), 0) as paid_revenue',
                    [OrderStatus::Paid->value, OrderStatus::Paid->value],
                )
                ->first();

            /** @var object{total_gateways: int|string|null, enabled_gateways: int|string|null}|null $gatewaySummary */
            $gatewaySummary = PaymentGateway::query()
                ->toBase()
                ->selectRaw('COUNT(*) as total_gateways, SUM(CASE WHEN is_enabled = 1 THEN 1 ELSE 0 END) as enabled_gateways')
                ->first();

            $pendingManual = Payment::query()
                ->where('gateway_driver', 'manual')
                ->where('status', PaymentStatus::PendingReview->value)
                ->count();

            $usersByRole = User::query()
                ->selectRaw('role, COUNT(*) as total')
                ->groupBy('role')
                ->pluck('total', 'role')
                ->map(fn (mixed $v): int => (int) $v)
                ->all();

            $unreadInquiries = ContactInquiry::query()->where('status', 'new')->count();
            $pendingCustomerReviews = CustomerReview::query()->where('status', CustomerReview::STATUS_PENDING)->count();
            $approvedCustomerReviews = CustomerReview::query()->approved()->count();
            $averageCustomerRating = $approvedCustomerReviews > 0
                ? round((float) CustomerReview::query()->approved()->avg('rating'), 1)
                : 0.0;
            $activeHandoffs = AiConversation::query()
                ->whereIn('status', [AiConversation::STATUS_AWAITING_PERMISSION, AiConversation::STATUS_HUMAN_HANDOFF])
                ->count();

            $badges['pending_manual_orders'] = $pendingManual;
            $badges['unread_inquiries'] = $unreadInquiries;
            $badges['pending_customer_reviews'] = $pendingCustomerReviews;
            $badges['active_handoffs'] = $activeHandoffs;

            $paidRevenue = (int) ($orderSummary->paid_revenue ?? 0);

            $recentAudit = AuditLog::query()
                ->with('actor:id,name')
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(static fn (AuditLog $log): array => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'actor_name' => $log->actor !== null ? $log->actor->name : 'System',
                    'auditable_type' => $log->auditable_type,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])
                ->values()
                ->all();

            // 30-day trailing daily revenue & order telemetry (portable across SQLite/MySQL/PostgreSQL)
            $startDay = now()->subDays(29)->startOfDay();
            $dailyBuckets = [];
            for ($i = 0; $i < 30; $i++) {
                $d = $startDay->copy()->addDays($i);
                $key = $d->format('Y-m-d');
                $dailyBuckets[$key] = [
                    'date' => $key,
                    'label' => $d->format('M j'),
                    'orders' => 0,
                    'paid_orders' => 0,
                    'revenue_cents' => 0,
                ];
            }

            $recentOrders30d = Order::query()
                ->where('created_at', '>=', $startDay)
                ->get(['status', 'total_cents', 'created_at']);

            foreach ($recentOrders30d as $ord) {
                $dayKey = $ord->created_at?->format('Y-m-d');
                if ($dayKey !== null && isset($dailyBuckets[$dayKey])) {
                    $dailyBuckets[$dayKey]['orders']++;
                    if ($ord->status === OrderStatus::Paid) {
                        $dailyBuckets[$dayKey]['paid_orders']++;
                        $dailyBuckets[$dayKey]['revenue_cents'] += (int) $ord->total_cents;
                    }
                }
            }

            // Clickable order status pipeline counts
            $statusCountsRaw = Order::query()
                ->toBase()
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->map(static fn (mixed $v): int => (int) $v)
                ->all();

            $orderPipeline = [
                'pending' => $statusCountsRaw[OrderStatus::Pending->value] ?? 0,
                'processing' => $statusCountsRaw[OrderStatus::Processing->value] ?? 0,
                'paid' => $statusCountsRaw[OrderStatus::Paid->value] ?? 0,
                'cancelled_or_refunded' => ($statusCountsRaw[OrderStatus::Cancelled->value] ?? 0)
                    + ($statusCountsRaw[OrderStatus::Refunded->value] ?? 0)
                    + ($statusCountsRaw[OrderStatus::Failed->value] ?? 0),
            ];

            // Multi-currency financial matrix
            $currencyRows = Order::query()
                ->toBase()
                ->selectRaw(
                    'currency, COUNT(*) as order_count, COALESCE(SUM(CASE WHEN status = ? THEN total_cents ELSE 0 END), 0) as paid_cents, COALESCE(SUM(CASE WHEN status IN (?, ?) THEN total_cents ELSE 0 END), 0) as pending_cents',
                    [OrderStatus::Paid->value, OrderStatus::Pending->value, OrderStatus::Processing->value],
                )
                ->groupBy('currency')
                ->get();

            $financialByCurrency = [];
            foreach ($currencyRows as $row) {
                $curr = strtoupper((string) ($row->currency ?? 'USD'));
                $paid = (int) ($row->paid_cents ?? 0);
                $pend = (int) ($row->pending_cents ?? 0);
                $financialByCurrency[] = [
                    'currency' => $curr,
                    'order_count' => (int) ($row->order_count ?? 0),
                    'paid_cents' => $paid,
                    'formatted_paid' => Money::format($paid, $curr),
                    'pending_cents' => $pend,
                    'formatted_pending' => Money::format($pend, $curr),
                ];
            }
            if ($financialByCurrency === []) {
                $defaultCurr = $settings->defaultCurrency();
                $financialByCurrency[] = [
                    'currency' => $defaultCurr,
                    'order_count' => 0,
                    'paid_cents' => 0,
                    'formatted_paid' => Money::format(0, $defaultCurr),
                    'pending_cents' => 0,
                    'formatted_pending' => Money::format(0, $defaultCurr),
                ];
            }

            // This month executive summary
            $monthStart = now()->startOfMonth();
            /** @var object{paid_orders: int|string|null, paid_revenue: int|string|null}|null $monthOrderStats */
            $monthOrderStats = Order::query()
                ->where('created_at', '>=', $monthStart)
                ->toBase()
                ->selectRaw(
                    'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid_orders, COALESCE(SUM(CASE WHEN status = ? THEN total_cents ELSE 0 END), 0) as paid_revenue',
                    [OrderStatus::Paid->value, OrderStatus::Paid->value],
                )
                ->first();

            $monthRevenue = (int) ($monthOrderStats->paid_revenue ?? 0);
            $thisMonth = [
                'revenue_cents' => $monthRevenue,
                'formatted_revenue' => Money::format($monthRevenue, $settings->defaultCurrency()),
                'paid_orders' => (int) ($monthOrderStats->paid_orders ?? 0),
                'new_users' => User::query()->where('created_at', '>=', $monthStart)->count(),
                'inquiries' => ContactInquiry::query()->where('created_at', '>=', $monthStart)->count(),
                'published_posts' => Post::query()
                    ->where('status', PostStatus::Published->value)
                    ->where('published_at', '>=', $monthStart)
                    ->count(),
            ];

            // Live security & operational posture checks
            $postureAlerts = [];
            if ((bool) config('app.debug') && app()->isProduction()) {
                $postureAlerts[] = [
                    'code' => 'app_debug',
                    'severity' => 'warning',
                    'title' => 'APP_DEBUG is enabled in production',
                    'detail' => 'Disable APP_DEBUG in .env immediately to prevent stack trace disclosure.',
                    'action_to' => '/admin/settings?section=diagnostics',
                    'action_label' => 'Inspect Diagnostics',
                ];
            }
            if ((int) ($gatewaySummary->enabled_gateways ?? 0) === 0) {
                $postureAlerts[] = [
                    'code' => 'no_gateways',
                    'severity' => 'warning',
                    'title' => 'No live payment gateways enabled',
                    'detail' => 'Enable at least one configured gateway so paid packages can be purchased.',
                    'action_to' => '/admin/payments',
                    'action_label' => 'Configure Gateways',
                ];
            }
            if ($pendingManual > 0) {
                $postureAlerts[] = [
                    'code' => 'pending_manual',
                    'severity' => 'info',
                    'title' => "{$pendingManual} manual bank/MFS transfer(s) awaiting verification",
                    'detail' => 'Verify transfer references to release customer licenses and invoices.',
                    'action_to' => '/admin/orders?status=processing',
                    'action_label' => 'Review Transfers',
                ];
            }
            if ($activeHandoffs > 0) {
                $postureAlerts[] = [
                    'code' => 'active_handoffs',
                    'severity' => 'info',
                    'title' => "{$activeHandoffs} active AI Brain / Telegram handoff thread(s)",
                    'detail' => 'Respond live from the Automation Console or Telegram bot.',
                    'action_to' => '/admin/automation',
                    'action_label' => 'Open Live Inbox',
                ];
            }
            if ($pendingCustomerReviews > 0) {
                $postureAlerts[] = [
                    'code' => 'pending_reviews',
                    'severity' => 'info',
                    'title' => "{$pendingCustomerReviews} customer satisfaction review(s) awaiting moderation",
                    'detail' => 'Verify, approve, and post a Founder reply to publish new social proof.',
                    'action_to' => '/admin/reviews',
                    'action_label' => 'Moderate Reviews',
                ];
            }

            $payload['platform'] = [
                'metrics' => [
                    'total_users' => array_sum($usersByRole),
                    'users_by_role' => $usersByRole,
                    'published_posts' => Post::query()->where('status', PostStatus::Published->value)->count(),
                    'total_products' => Product::query()->count(),
                    'paid_orders' => (int) ($orderSummary->paid_orders ?? 0),
                    'total_orders' => (int) ($orderSummary->total_orders ?? 0),
                    'pending_manual_verifications' => $pendingManual,
                    'revenue_cents' => $paidRevenue,
                    'formatted_revenue' => Money::format($paidRevenue),
                    'enabled_gateways' => (int) ($gatewaySummary->enabled_gateways ?? 0),
                    'total_gateways' => (int) ($gatewaySummary->total_gateways ?? 7),
                    'unread_inquiries' => $unreadInquiries,
                    'pending_customer_reviews' => $pendingCustomerReviews,
                    'approved_customer_reviews' => $approvedCustomerReviews,
                    'average_customer_rating' => $averageCustomerRating,
                    'active_handoffs' => $activeHandoffs,
                    'cv_downloads' => $settings->cvDownloadsCount(),
                    'php_version' => PHP_VERSION,
                    'laravel_version' => app()->version(),
                ],
                'recent_audit' => $recentAudit,
                'analytics' => [
                    'daily_30d' => array_values($dailyBuckets),
                    'order_pipeline' => $orderPipeline,
                    'financial_by_currency' => $financialByCurrency,
                    'this_month' => $thisMonth,
                    'posture_alerts' => $postureAlerts,
                ],
            ];
        }

        $payload['badges'] = $badges;

        return response()->json($payload);
    }
}
