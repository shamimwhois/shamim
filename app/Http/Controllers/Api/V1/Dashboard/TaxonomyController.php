<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ProductCategory;
use App\Models\Tag;
use App\Support\ApiPresenter;
use App\Support\ContentCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaxonomyController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'categories' => Category::query()->orderBy('name')->get()->map(fn (Category $c): array => ApiPresenter::category($c))->values()->all(),
            'tags' => Tag::query()->orderBy('name')->get()->map(fn (Tag $t): array => ApiPresenter::tag($t))->values()->all(),
            'product_categories' => ProductCategory::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn (ProductCategory $c): array => ApiPresenter::productCategory($c))->values()->all(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        /** @var array{name: string, description?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80', Rule::unique(Category::class, 'name')],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        $slug = Str::slug($validated['name']);

        if ($slug === '' || Category::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'name' => ['A category with an equivalent URL slug already exists.'],
            ]);
        }

        $category = Category::query()->create([
            'name' => trim($validated['name']),
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
        ]);
        ContentCache::flush();

        return response()->json([
            'message' => 'Category created.',
            'category' => ApiPresenter::category($category),
        ], 201);
    }

    public function destroyCategory(Category $category): JsonResponse
    {
        $category->delete();
        ContentCache::flush();

        return response()->json(['message' => 'Category deleted.']);
    }

    public function storeTag(Request $request): JsonResponse
    {
        /** @var array{name: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::unique(Tag::class, 'name')],
        ]);

        $slug = Str::slug($validated['name']);

        if ($slug === '' || Tag::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'name' => ['A tag with an equivalent URL slug already exists.'],
            ]);
        }

        $tag = Tag::query()->create([
            'name' => trim($validated['name']),
            'slug' => $slug,
        ]);
        ContentCache::flush();

        return response()->json([
            'message' => 'Tag created.',
            'tag' => ApiPresenter::tag($tag),
        ], 201);
    }

    public function destroyTag(Tag $tag): JsonResponse
    {
        $tag->delete();
        ContentCache::flush();

        return response()->json(['message' => 'Tag deleted.']);
    }

    public function storeProductCategory(Request $request): JsonResponse
    {
        /** @var array{name: string, description?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80', Rule::unique(ProductCategory::class, 'name')],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        $slug = Str::slug($validated['name']);

        if ($slug === '' || ProductCategory::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'name' => ['A marketplace category with an equivalent URL slug already exists.'],
            ]);
        }

        $category = ProductCategory::query()->create([
            'name' => trim($validated['name']),
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
        ]);
        ContentCache::flush();

        return response()->json([
            'message' => 'Marketplace category created.',
            'product_category' => ApiPresenter::productCategory($category),
        ], 201);
    }

    public function destroyProductCategory(ProductCategory $productCategory): JsonResponse
    {
        $productCategory->delete();
        ContentCache::flush();

        return response()->json(['message' => 'Marketplace category deleted.']);
    }
}
