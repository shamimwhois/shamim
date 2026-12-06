<?php

namespace App\Observers;

use App\Actions\Posts\SyncTaxonomyCounts;
use App\Models\Post;
use App\Support\ContentCache;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for reconciling denormalised taxonomy counters and
 * invalidating cached public projections whenever a post changes.
 */
class PostObserver
{
    /**
     * Tag IDs captured prior to a hard `forceDelete()` cascade.
     *
     * @var array<int, list<int>>
     */
    private static array $forceDeletingTagIds = [];

    /**
     * Previous category IDs captured before a post save so category moves
     * always decrement the departing category.
     *
     * @var array<int, int|null>
     */
    private static array $previousCategoryIds = [];

    public function __construct(protected SyncTaxonomyCounts $syncCounts) {}

    /**
     * Capture the pre-save category_id so reassignments recount both categories.
     */
    public function saving(Post $post): void
    {
        if ($post->exists && $post->isDirty('category_id')) {
            $original = $post->getOriginal('category_id');
            self::$previousCategoryIds[$post->id] = $original !== null ? (int) $original : null;
        }
    }

    /**
     * Reconcile counters only when taxonomy-affecting fields changed, and
     * invalidate public caches when visible content changed.
     */
    public function saved(Post $post): void
    {
        $previousCategoryId = self::$previousCategoryIds[$post->id] ?? null;
        unset(self::$previousCategoryIds[$post->id]);

        if ($post->wasRecentlyCreated || $post->wasChanged(['category_id', 'status', 'published_at'])) {
            $this->syncCounts->handle($post, $previousCategoryId);
        }

        if ($post->wasRecentlyCreated || $post->wasChanged(['title', 'slug', 'excerpt', 'body_html', 'category_id', 'status', 'is_featured', 'published_at'])) {
            ContentCache::flush();
        }
    }

    /**
     * Capture attached tag IDs before a hard delete cascades `post_tag` rows.
     */
    public function forceDeleting(Post $post): void
    {
        /** @var list<int> $tagIds */
        $tagIds = DB::table('post_tag')
            ->where('post_id', $post->id)
            ->pluck('tag_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        self::$forceDeletingTagIds[$post->id] = $tagIds;
    }

    /**
     * Reconcile counters after a post is soft-deleted.
     */
    public function deleted(Post $post): void
    {
        if ($post->isForceDeleting()) {
            return;
        }

        $this->syncCounts->handle($post);
        ContentCache::flush();
    }

    /**
     * Reconcile counters after a post is permanently deleted.
     */
    public function forceDeleted(Post $post): void
    {
        $tagIds = self::$forceDeletingTagIds[$post->id] ?? [];
        unset(self::$forceDeletingTagIds[$post->id]);

        $this->syncCounts->handle($post, null, $tagIds);
        ContentCache::flush();
    }

    /**
     * Reconcile counters after a soft-deleted post is restored.
     */
    public function restored(Post $post): void
    {
        $this->syncCounts->handle($post);
        ContentCache::flush();
    }
}
