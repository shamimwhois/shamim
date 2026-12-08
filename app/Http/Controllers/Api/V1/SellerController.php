<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AccountPermission;
use App\Enums\LicenseType;
use App\Enums\OrderStatus;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Security\SecureFileUploadGuard;
use App\Support\ApiPresenter;
use App\Support\MarkdownRenderer;
use App\Support\Money;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SellerController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canManageAll = $user->hasAnyPermission(AccountPermission::ManageAnyProduct, AccountPermission::ReviewProducts);
        $scopeSellerId = $canManageAll ? null : $user->id;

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
            ->limit(6)
            ->get()
            ->map(fn (Product $p): array => ApiPresenter::product($p, includeSellerFields: true))
            ->values()
            ->all();

        return response()->json([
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
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canManageAll = $user->hasAnyPermission(AccountPermission::ManageAnyProduct, AccountPermission::ReviewProducts);
        $scope = trim((string) $request->query('scope', $canManageAll ? 'all' : 'mine'));
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $query = Product::query()
            ->cardColumns()
            ->when(! $canManageAll || $scope === 'mine', fn ($q) => $q->where('user_id', $user->id))
            ->when($canManageAll && $scope === 'review', fn ($q) => $q->where('status', ProductStatus::Submitted->value))
            ->with(['category', 'seller'])
            ->latest('updated_at');

        if ($search !== '') {
            SqlLike::whereContains($query, ['name', 'slug', 'tagline'], $search);
        }

        if ($status !== '' && ProductStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $products = $query->paginate(20);

        $categories = ProductCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ProductCategory $c): array => ApiPresenter::productCategory($c))
            ->values()
            ->all();

        $pendingReviewCount = $canManageAll
            ? Product::query()->where('status', ProductStatus::Submitted->value)->count()
            : Product::query()->where('user_id', $user->id)->where('status', ProductStatus::Submitted->value)->count();

        return response()->json([
            'data' => collect($products->items())
                ->map(fn (Product $p): array => ApiPresenter::productSummary($p, includeSellerFields: true))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
            'pending_review_count' => $pendingReviewCount,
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

    public function storeProduct(Request $request, MarkdownRenderer $renderer, SecureFileUploadGuard $uploadGuard): JsonResponse
    {
        Gate::authorize('create', Product::class);

        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateProductPayload($request);

        $product = new Product;
        $product->user_id = $user->id;
        $downgraded = $this->hydrateProduct($product, $validated, $renderer, $user);
        $this->handleArtifactUpload($request, $product, $uploadGuard);
        $product->save();
        $product->load(['category', 'seller']);

        return response()->json([
            'message' => $downgraded
                ? 'Package submitted for administrator review before public listing.'
                : 'Package created.',
            'product' => ApiPresenter::product($product, includeSellerFields: true),
        ], 201);
    }

    public function updateProduct(Request $request, Product $product, MarkdownRenderer $renderer, SecureFileUploadGuard $uploadGuard): JsonResponse
    {
        Gate::authorize('update', $product);

        /** @var User $user */
        $user = $request->user();

        $validated = $this->validateProductPayload($request, $product->id);

        $downgraded = $this->hydrateProduct($product, $validated, $renderer, $user);
        if ($request->boolean('remove_artifact') && $product->artifact_path !== null) {
            if (str_starts_with($product->artifact_path, 'products/') && ! str_contains($product->artifact_path, '..') && ! str_contains($product->artifact_path, '\\')) {
                Storage::disk($product->artifact_disk ?: 'local')->delete($product->artifact_path);
            }
            $product->artifact_path = null;
            $product->artifact_name = null;
            $product->artifact_size = null;
        }
        $this->handleArtifactUpload($request, $product, $uploadGuard);
        $product->save();
        $product->load(['category', 'seller']);

        return response()->json([
            'message' => $downgraded
                ? 'Package submitted for administrator review.'
                : 'Package updated.',
            'product' => ApiPresenter::product($product, includeSellerFields: true),
        ]);
    }

    public function reviewProduct(Request $request, Product $product, AuditLogger $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasAnyPermission(AccountPermission::ReviewProducts, AccountPermission::ManageAnyProduct)) {
            abort(403, 'You do not have permission to review marketplace packages.');
        }

        /** @var array{decision: string, review_notes?: string|null} $validated */
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject', 'archive'])],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldStatus = $product->status->value;

        if ($validated['decision'] === 'approve') {
            $product->status = ProductStatus::Published;
            $product->published_at ??= now()->toImmutable();
            $product->review_notes = null;
            $message = 'Package approved and published to the marketplace.';
        } elseif ($validated['decision'] === 'archive') {
            $product->status = ProductStatus::Archived;
            $product->review_notes = isset($validated['review_notes']) ? trim((string) $validated['review_notes']) ?: null : $product->review_notes;
            $message = 'Package archived.';
        } else {
            $product->status = ProductStatus::Draft;
            $product->published_at = null;
            $product->review_notes = isset($validated['review_notes']) ? trim((string) $validated['review_notes']) ?: null : null;
            $message = 'Package returned to draft for seller revisions.';
        }

        $product->save();
        $product->load(['category', 'seller']);

        $audit->record($user, 'product.reviewed', 'Product', $product->id, ['status' => $oldStatus], ['status' => $product->status->value, 'decision' => $validated['decision']], $request);

        return response()->json([
            'message' => $message,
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
            'composer_package' => ['nullable', 'string', 'max:160', 'regex:/^[a-z0-9](?:[_.-]?[a-z0-9]+)*\/[a-z0-9](?:[._-]?[a-z0-9]+)*$/'],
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
    private function hydrateProduct(Product $product, array $validated, MarkdownRenderer $renderer, User $actor): bool
    {
        $canReviewOrManageAll = $actor->hasAnyPermission(
            AccountPermission::ReviewProducts,
            AccountPermission::ManageAnyProduct,
        );

        $pricingModel = PricingModel::from((string) $validated['pricing_model']);
        $priceCents = $pricingModel === PricingModel::Free ? 0 : (int) $validated['price_cents'];
        $requestedStatus = ProductStatus::from((string) $validated['status']);
        $downgraded = false;

        if ($requestedStatus === ProductStatus::Published && ! $canReviewOrManageAll) {
            // Preserve already-published packages on metadata updates only if the product was already published;
            // newly submitted or non-published packages require explicit reviewer approval.
            if ($product->exists && $product->status === ProductStatus::Published) {
                $status = ProductStatus::Published;
            } else {
                $status = ProductStatus::Submitted;
                $downgraded = true;
            }
        } else {
            $status = $requestedStatus;
        }

        $name = trim((string) $validated['name']);
        $explicitSlug = is_string($validated['slug'] ?? null) ? trim($validated['slug']) : '';
        $slug = $explicitSlug !== ''
            ? $explicitSlug
            : Product::generateUniqueSlug($name, $product->exists ? $product->id : null);

        $product->product_category_id = isset($validated['product_category_id']) ? (int) $validated['product_category_id'] : null;
        $product->name = $name;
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
        $product->composer_package = is_string($validated['composer_package'] ?? null) && trim($validated['composer_package']) !== ''
            ? strtolower(trim($validated['composer_package']))
            : null;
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

        if ($actor->hasPermission(AccountPermission::ManageAnyProduct) && array_key_exists('is_featured', $validated)) {
            $product->is_featured = (bool) $validated['is_featured'];
        }

        return $downgraded;
    }

    private function handleArtifactUpload(Request $request, Product $product, SecureFileUploadGuard $uploadGuard): void
    {
        $file = $request->file('artifact');

        if (! $file instanceof UploadedFile) {
            return;
        }

        // Verify binary magic bytes, Zip-Slip, Zip-Bomb, active PDF exploits & safe display filename before storing
        $inspected = $uploadGuard->inspectSellerArtifact($file, 'artifact');

        if ($product->artifact_path !== null && Storage::disk($product->artifact_disk ?: 'local')->exists($product->artifact_path)) {
            Storage::disk($product->artifact_disk ?: 'local')->delete($product->artifact_path);
        }

        $storedPath = $file->store('products/artifacts', 'local');

        if (is_string($storedPath)) {
            $product->artifact_disk = 'local';
            $product->artifact_path = $storedPath;
            $product->artifact_name = $inspected['original_name'];
            $product->artifact_size = $inspected['size_bytes'] ?: null;
        }
    }
}
