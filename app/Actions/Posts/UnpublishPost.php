<?php

namespace App\Actions\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use Illuminate\Events\NullDispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Returns a published or archived post to draft and removes it from every
 * public surface, clearing `published_at` so the status/timestamp invariant holds.
 */
class UnpublishPost
{
    public function __construct(protected SyncTaxonomyCounts $syncCounts) {}

    /**
     * Return the post to draft status.
     */
    public function handle(Post $post): Post
    {
        if ($post->status === PostStatus::Draft && $post->published_at === null) {
            return $post;
        }

        return DB::transaction(function () use ($post): Post {
            $post->forceFill([
                'status' => PostStatus::Draft,
                'published_at' => null,
            ])->save();

            if (! Post::getEventDispatcher() || Post::getEventDispatcher() instanceof NullDispatcher) {
                $this->syncCounts->handle($post);
            }

            return $post;
        });
    }
}
