<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Selects further reading for a post with deterministic ranking, lean card
 * columns, and versioned caching.
 */
class ResolveRelatedPosts
{
    protected const int TAG_FANOUT = 8;

    /**
     * Get up to $limit related published posts.
     *
     * @return Collection<int, Post>
     */
    public function handle(Post $post, int $limit = 3): Collection
    {
        $post->loadMissing('tags:id,slug');

        /** @var list<string> $tagSlugs */
        $tagSlugs = $post->tags
            ->take(self::TAG_FANOUT)
            ->pluck('slug')
            ->filter(fn (mixed $slug): bool => is_string($slug))
            ->values()
            ->all();

        if ($tagSlugs === [] && $post->category_id === null) {
            return new Collection;
        }

        /** @var list<int> $rankedIds */
        $rankedIds = ContentCache::flexible(
            "related.{$post->getKey()}.{$limit}",
            900,
            3600,
            function () use ($post, $tagSlugs, $limit): array {
                $candidates = Post::query()
                    ->published()
                    ->select(['id', 'category_id', 'published_at'])
                    ->with('tags:id,slug')
                    ->whereKeyNot($post->getKey())
                    ->where(function (Builder $query) use ($post, $tagSlugs): void {
                        if ($tagSlugs !== []) {
                            $query->whereHas('tags', fn (Builder $tags) => $tags->whereIn('slug', $tagSlugs));
                        }

                        if ($post->category_id !== null) {
                            $method = $tagSlugs !== [] ? 'orWhere' : 'where';
                            $query->{$method}('category_id', $post->category_id);
                        }
                    })
                    ->recent()
                    ->limit($limit * 12)
                    ->get();

                return $this->rank($post, $candidates, $tagSlugs)
                    ->take($limit)
                    ->pluck('id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();
            },
        );

        if ($rankedIds === []) {
            return new Collection;
        }

        $hydrated = Post::query()
            ->published()
            ->cardColumns()
            ->with(['category:id,name,slug,color,description,posts_count', 'tags:id,name,slug,posts_count'])
            ->withCount(['approvedComments as comments_count'])
            ->whereIn('id', $rankedIds)
            ->get()
            ->keyBy('id');

        $ordered = new Collection;

        foreach ($rankedIds as $id) {
            if ($hydrated->has($id)) {
                $ordered->push($hydrated->get($id));
            }
        }

        return $ordered;
    }

    /**
     * Rank candidates by tag overlap, then category match, then recency & ID tiebreaker.
     *
     * @param  Collection<int, Post>  $candidates
     * @param  list<string>  $tagSlugs
     * @return Collection<int, Post>
     */
    protected function rank(Post $post, Collection $candidates, array $tagSlugs): Collection
    {
        return $candidates
            ->sortByDesc(function (Post $candidate) use ($post, $tagSlugs): array {
                $sharedTags = $candidate->tags->whereIn('slug', $tagSlugs)->count();
                $sameCategory = $post->category_id !== null && $candidate->category_id === $post->category_id;

                return [
                    $sharedTags,
                    $sameCategory ? 1 : 0,
                    $candidate->published_at?->getTimestamp() ?? 0,
                    $candidate->id,
                ];
            })
            ->values();
    }
}
