<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Product;
use App\Support\ContentCache;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

/**
 * XML sitemap covering indexable canonical URLs with versioned caching.
 *
 * Filtered blog query URLs (`?category=` / `?tag=`) carry `<meta name="robots" content="noindex">`
 * and are deliberately excluded so the sitemap never contradicts robots directives.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $xml = ContentCache::flexible('sitemap.xml', 1800, 3600, function (): string {
            $posts = Post::query()
                ->published()
                ->recent()
                ->select(['id', 'slug', 'is_featured', 'updated_at', 'published_at'])
                ->get();

            $products = Schema::hasTable('products')
                ? Product::query()
                    ->published()
                    ->orderByDesc('is_featured')
                    ->orderByDesc('updated_at')
                    ->select(['id', 'slug', 'is_featured', 'updated_at', 'published_at'])
                    ->get()
                : collect();

            $firstPost = $posts->first();
            $firstProduct = $products->first();
            $latestPost = $firstPost !== null ? ($firstPost->updated_at ?? $firstPost->published_at) : null;
            $latestProduct = $firstProduct !== null ? ($firstProduct->updated_at ?? $firstProduct->published_at) : null;
            $staticLastMod = $latestPost && $latestProduct
                ? ($latestPost->greaterThan($latestProduct) ? $latestPost : $latestProduct)
                : ($latestPost ?? $latestProduct);

            return view('sitemap', [
                'posts' => $posts,
                'products' => $products,
                'staticLastMod' => $staticLastMod,
            ])->render();
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800, stale-while-revalidate=1800',
        ]);
    }
}
