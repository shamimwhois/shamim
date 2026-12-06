<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Tag;
use App\Support\ApiPresenter;
use App\Support\ContentCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TaxonomyController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'categories' => Category::query()->orderBy('name')->get()->map(fn (Category $c): array => ApiPresenter::category($c))->values()->all(),
            'tags' => Tag::query()->orderBy('name')->get()->map(fn (Tag $t): array => ApiPresenter::tag($t))->values()->all(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        /** @var array{name: string, description?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80', Rule::unique(Category::class, 'name')],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        $category = Category::query()->create([
            'name' => trim($validated['name']),
            'slug' => Str::slug($validated['name']),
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

        $tag = Tag::query()->create([
            'name' => trim($validated['name']),
            'slug' => Str::slug($validated['name']),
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
}
