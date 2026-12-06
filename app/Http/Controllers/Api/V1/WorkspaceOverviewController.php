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
use App\Models\Comment;
use App\Models\ContactInquiry;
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
 * Seller Studio, and Admin Governance telemetry into a single API payload.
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

            $recentProducts = Product::query()
                ->when($scopeSellerId !== null, fn ($q) => $q->where('user_id', $scopeSellerId))
                ->with(['category', 'seller'])
                ->latest('updated_at')
                ->limit(5)
                ->get()
                ->map(fn (Product $p): array => ApiPresenter::product($p, includeSellerFields: true))
                ->values()
                ->all();

            $payload['commerce'] = [
                'scope' => $canManageAllProducts ? 'platform' : 'seller',
                'metrics' => [
                    'total_products' => (int) ($productStats->total ?? 0),
                    'published_products' => (int) ($productStats->published ?? 0),
                    'pending_review_products' => (int) ($productStats->pending_review ?? 0),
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
            $paidRevenue = (int) Order::query()->where('status', OrderStatus::Paid->value)->sum('total_cents');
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

            $payload['platform'] = [
                'metrics' => [
                    'total_users' => User::query()->count(),
                    'users_by_role' => $usersByRole,
                    'published_posts' => Post::query()->where('status', PostStatus::Published->value)->count(),
                    'total_products' => Product::query()->count(),
                    'paid_orders' => Order::query()->where('status', OrderStatus::Paid->value)->count(),
                    'total_orders' => Order::query()->count(),
                    'pending_manual_verifications' => $pendingManual,
                    'revenue_cents' => $paidRevenue,
                    'formatted_revenue' => Money::format($paidRevenue),
                    'enabled_gateways' => PaymentGateway::query()->where('is_enabled', true)->count(),
                    'unread_inquiries' => ContactInquiry::query()->where('status', 'new')->count(),
                    'cv_downloads' => $settings->cvDownloadsCount(),
                    'php_version' => PHP_VERSION,
                    'laravel_version' => app()->version(),
                ],
            ];
        }

        return response()->json($payload);
    }
}
