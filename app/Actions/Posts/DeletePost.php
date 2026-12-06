<?php

namespace App\Actions\Posts;

use App\Models\Post;
use Illuminate\Events\NullDispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Soft-deletes and restores posts atomically while keeping taxonomy counters accurate.
 */
class DeletePost
{
    public function __construct(protected SyncTaxonomyCounts $syncCounts) {}

    /**
     * Soft-delete the post and reconcile its taxonomy counters afterwards.
     */
    public function handle(Post $post): void
    {
        DB::transaction(function () use ($post): void {
            $post->delete();

            if (! Post::getEventDispatcher() || Post::getEventDispatcher() instanceof NullDispatcher) {
                $this->syncCounts->handle($post);
            }
        });
    }

    /**
     * Restore a soft-deleted post and reconcile its taxonomy counters.
     */
    public function restore(Post $post): Post
    {
        return DB::transaction(function () use ($post): Post {
            $post->restore();

            if (! Post::getEventDispatcher() || Post::getEventDispatcher() instanceof NullDispatcher) {
                $this->syncCounts->handle($post);
            }

            return $post;
        });
    }
}
