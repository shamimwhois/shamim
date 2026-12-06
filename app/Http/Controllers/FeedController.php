<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Support\ContentCache;
use Illuminate\Http\Response;

/**
 * RSS 2.0 feed for published writing.
 *
 * Uses eager-loaded relations (zero N+1 queries), stale-while-revalidate
 * caching scoped by canonical origin & version (automatically invalidated on
 * post/taxonomy mutations), and safe CDATA escaping.
 */
class FeedController extends Controller
{
    public function __invoke(): Response
    {
        $xml = ContentCache::flexible('feed.xml', 1800, 3600, function (): string {
            $posts = Post::query()
                ->published()
                ->recent()
                ->select([
                    'id',
                    'user_id',
                    'category_id',
                    'title',
                    'slug',
                    'excerpt',
                    'body_html',
                    'published_at',
                ])
                ->with([
                    'user:id,name',
                    'category:id,name',
                    'tags:id,name',
                ])
                ->limit(30)
                ->get();

            return view('feed', ['posts' => $posts])->render();
        });

        return response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800, stale-while-revalidate=1800',
        ]);
    }
}
