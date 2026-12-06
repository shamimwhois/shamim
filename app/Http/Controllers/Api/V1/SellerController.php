<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\LicenseType;
use App\Enums\OrderStatus;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Support\ApiPresenter;
use App\Support\MarkdownRenderer;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SellerController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $scopeSellerId = $user->isAdmin() ? null : $user->id;

        /** @var object{total: int|string|null, published: int|string|null}|null $productStats */
        $productStats = Product::query()
            ->when($scopeSellerId !== null, fn ($q) => $q->where('user_id', $scopeSellerId))
            ->toBase()
            ->selectRaw(
                'COUNT(*) as total, SUM(CASE WHEN status = ? AND published_at IS NOT NULL THEN 1 ELSE 0 END) as published',
                [ProductStatus::Published->value],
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
            ->limit(6)
            ->get()
            ->map(fn (Product $p): array => ApiPresenter::product($p, includeSellerFields: true))
            ->values()
            ->all();

        return response()->json([
            'metrics' => [
                'total_products' => (int) ($productStats->total ?? 0),
                'published_products' => (int) ($productStats->published ?? 0),
                'total_sales' => (int) ($salesStats->sales ?? 0),
                'gross_cents' => $gross,
                'formatted_gross' => Money::format($gross),
                'commission_cents' => $commission,
                'formatted_commission' => Money::format($commission),
                'net_cents' => $net,
                'formatted_net' => Money::format($net),
            ],
            'recent_products' => $recentProducts,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $products = Product::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->with(['category', 'seller'])
            ->latest('updated_at')
            ->paginate(20);

        $categories = ProductCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ProductCategory $c): array => ApiPresenter::productCategory($c))
            ->values()
            ->all();

        return response()->json([
            'data' => collect($products->items())
                ->map(fn (Product $p): array => ApiPresenter::product($p, includeSellerFields: true))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
            'categories' => $categories,
        ]);
    }

    public function showProduct(Product $product): JsonResponse
    {
        Gate::authorize('update', $product);
        $product->load(['category', 'seller']);

        return response()->json([
            'product' => ApiPresenter::product($product, includeSellerFields: true),
        ]);
    }

    public function storeProduct(Request $request, MarkdownRenderer $renderer): JsonResponse
    {
        Gate::authorize('create', Product::class);

        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateProductPayload($request);

        $product = new Product;
        $product->user_id = $user->id;
        $this->hydrateProduct($product, $validated, $renderer, $user->isAdmin());
        $this->handleArtifactUpload($request, $product);
        $product->save();
        $product->load(['category', 'seller']);

        return response()->json([
            'message' => 'Package created.',
            'product' => ApiPresenter::product($product, includeSellerFields: true),
        ], 201);
    }

    public function updateProduct(Request $request, Product $product, MarkdownRenderer $renderer): JsonResponse
    {
        Gate::authorize('update', $product);

        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateProductPayload($request, $product->id);

        $this->hydrateProduct($product, $validated, $renderer, $user->isAdmin());
        $this->handleArtifactUpload($request, $product);
        $product->save();
        $product->load(['category', 'seller']);

        return response()->json([
            'message' => 'Package updated.',
            'product' => ApiPresenter::product($product, includeSellerFields: true),
        ]);
    }

    public function destroyProduct(Product $product): JsonResponse
    {
        Gate::authorize('delete', $product);
        $product->delete();

        return response()->json(['message' => 'Package deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProductPayload(Request $request, ?int $ignoreId = null): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'product_category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'name' => ['required', 'string', 'min:3', 'max:180'],
            'slug' => ['nullable', 'string', 'max:180', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('products', 'slug')->ignore($ignoreId)],
            'tagline' => ['required', 'string', 'min:6', 'max:260'],
            'description' => ['required', 'string', 'min:10', 'max:40000'],
            'pricing_model' => ['required', Rule::enum(PricingModel::class)],
            'price_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
            'currency' => ['required', 'string', 'size:3', Rule::in(['USD', 'BDT', 'EUR', 'GBP'])],
            'license_type' => ['required', Rule::enum(LicenseType::class)],
            'version' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/', 'not_regex:/\.\./'],
            'changelog' => ['nullable', 'string', 'max:10000'],
            'demo_url' => ['nullable', 'url:http,https', 'max:500'],
            'docs_url' => ['nullable', 'url:http,https', 'max:500'],
            'repo_url' => ['nullable', 'url:http,https', 'max:500'],
            'composer_package' => ['nullable', 'string', 'max:160'],
            'features' => ['nullable', 'array', 'max:20'],
            'features.*' => ['string', 'max:200'],
            'requirements' => ['nullable', 'array', 'max:20'],
            'requirements.*' => ['string', 'max:200'],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'is_featured' => ['sometimes', 'boolean'],
            'artifact' => ['nullable', 'file', 'mimes:zip,gz,tar,pdf', 'max:51200'],
        ]);

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function hydrateProduct(Product $product, array $validated, MarkdownRenderer $renderer, bool $isAdmin): void
    {
        $pricingModel = PricingModel::from((string) $validated['pricing_model']);
        $priceCents = $pricingModel === PricingModel::Free ? 0 : (int) $validated['price_cents'];
        $status = ProductStatus::from((string) $validated['status']);

        $slug = is_string($validated['slug'] ?? null) && trim($validated['slug']) !== ''
            ? trim($validated['slug'])
            : Str::slug((string) $validated['name']);

        $product->product_category_id = isset($validated['product_category_id']) ? (int) $validated['product_category_id'] : null;
        $product->name = trim((string) $validated['name']);
        $product->slug = $slug;
        $product->tagline = trim((string) $validated['tagline']);
        $product->description = (string) $validated['description'];
        $product->description_html = $renderer->render($product->description);
        $product->pricing_model = $pricingModel;
        $product->price_cents = $priceCents;
        $product->currency = strtoupper((string) $validated['currency']);
        $product->license_type = LicenseType::from((string) $validated['license_type']);
        $product->version = trim((string) $validated['version']);
        $product->changelog = is_string($validated['changelog'] ?? null) ? $validated['changelog'] : null;
        $product->demo_url = is_string($validated['demo_url'] ?? null) ? $validated['demo_url'] : null;
        $product->docs_url = is_string($validated['docs_url'] ?? null) ? $validated['docs_url'] : null;
        $product->repo_url = is_string($validated['repo_url'] ?? null) ? $validated['repo_url'] : null;
        $product->composer_package = is_string($validated['composer_package'] ?? null) ? $validated['composer_package'] : null;
        /** @var array<int, string> $features */
        $features = is_array($validated['features'] ?? null) ? array_values($validated['features']) : [];
        /** @var array<int, string> $requirements */
        $requirements = is_array($validated['requirements'] ?? null) ? array_values($validated['requirements']) : [];
        $product->features_json = $features;
        $product->requirements_json = $requirements;
        $product->status = $status;

        if ($status === ProductStatus::Published && $product->published_at === null) {
            $product->published_at = now()->toImmutable();
        }

        if ($isAdmin && array_key_exists('is_featured', $validated)) {
            $product->is_featured = (bool) $validated['is_featured'];
        }
    }

    private function handleArtifactUpload(Request $request, Product $product): void
    {
        $file = $request->file('artifact');

        if (! $file instanceof UploadedFile) {
            return;
        }

        if ($product->artifact_path !== null && Storage::disk($product->artifact_disk ?: 'local')->exists($product->artifact_path)) {
            Storage::disk($product->artifact_disk ?: 'local')->delete($product->artifact_path);
        }

        $storedPath = $file->store('products/artifacts', 'local');

        if (is_string($storedPath)) {
            $product->artifact_disk = 'local';
            $product->artifact_path = $storedPath;
            $product->artifact_name = $file->getClientOriginalName();
            $product->artifact_size = $file->getSize() ?: null;
        }
    }
}
