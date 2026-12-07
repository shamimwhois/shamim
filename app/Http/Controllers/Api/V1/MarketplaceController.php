<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\CustomerReviewService;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\ApiPresenter;
use App\Support\ContentCache;
use App\Support\SqlLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MarketplaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $categorySlug = trim((string) $request->query('category', ''));
        $pricing = trim((string) $request->query('pricing', ''));
        $sort = trim((string) $request->query('sort', 'featured'));
        $perPage = max(1, min(24, (int) $request->query('per_page', '12')));

        $query = Product::query()
            ->published()
            ->cardColumns()
            ->with(['category', 'seller']);

        if ($search !== '') {
            SqlLike::whereContains($query, ['name', 'tagline', 'description', 'composer_package'], $search);
        }

        if ($categorySlug !== '') {
            $query->whereHas('category', fn (Builder $q) => $q->where('slug', $categorySlug));
        }

        if ($pricing === 'free') {
            $query->where('price_cents', 0);
        } elseif ($pricing === 'paid') {
            $query->where('price_cents', '>', 0);
        }

        match ($sort) {
            'newest' => $query->latest('published_at'),
            'price_asc' => $query->orderBy('price_cents')->latest('published_at'),
            'price_desc' => $query->orderByDesc('price_cents')->latest('published_at'),
            'popular' => $query->orderByDesc('sales_count')->orderByDesc('downloads_count'),
            default => $query->orderByDesc('is_featured')->latest('published_at'),
        };

        $paginator = $query->paginate($perPage);

        /** @var User|null $user */
        $user = $request->user('sanctum') ?? $request->user();
        $ownedIds = $user !== null
            ? $user->entitlements()->active()->pluck('product_id')->all()
            : [];

        $categories = ContentCache::flexible('api.v1.marketplace.categories', 180, 900, static function (): array {
            return ProductCategory::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (ProductCategory $c): array => ApiPresenter::productCategory($c))
                ->values()
                ->all();
        });

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (Product $product): array => ApiPresenter::productSummary(
                    $product,
                    owned: in_array($product->id, $ownedIds, true),
                ))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'categories' => $categories,
        ]);
    }

    public function show(
        Request $request,
        Product $product,
        PaymentGatewayManager $gateways,
        CustomerReviewService $reviews,
    ): JsonResponse {
        if (! $product->isPublished()) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        $product->load(['category', 'seller']);

        /** @var User|null $user */
        $user = Auth::guard('sanctum')->user() ?? $request->user();
        $owned = $user !== null && $user->ownsProduct($product);
        $voterHash = $reviews->voterHash($user?->id, (string) $request->ip());

        $availableGateways = $gateways->availableForCurrency($product->currency)
            ->map(fn (PaymentGateway $g): array => ApiPresenter::paymentGatewayPublic($g))
            ->values()
            ->all();

        return response()->json([
            'product' => ApiPresenter::product($product, owned: $owned),
            'available_gateways' => $availableGateways,
            'reviews_summary' => $reviews->summary($product->id),
            'reviews' => $reviews->productReviews($product->id, 12, $voterHash),
        ]);
    }
}
