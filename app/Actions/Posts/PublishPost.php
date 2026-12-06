<?php

namespace App\Actions\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use Illuminate\Events\NullDispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Makes a post publicly readable.
 *
 * Owns the `status = published` / `published_at !== null` invariant.
 */
class PublishPost
{
    public function __construct(protected SyncTaxonomyCounts $syncCounts) {}

    /**
     * Publish the post, if it is not already published.
     */
    public function handle(Post $post): Post
    {
        if ($post->status === PostStatus::Published && $post->published_at !== null) {
            return $post;
        }

        return DB::transaction(function () use ($post): Post {
            $post->forceFill([
                'status' => PostStatus::Published,
                'published_at' => $post->published_at ?? now(),
            ])->save();

            if (! Post::getEventDispatcher() || Post::getEventDispatcher() instanceof NullDispatcher) {
                $this->syncCounts->handle($post);
            }

            return $post;
        });
    }

    /**
     * Determine whether the post has the minimum authored content required to publish.
     */
    public function canPublish(Post $post): bool
    {
        return trim($post->title) !== '' && trim($post->body) !== '';
    }
}
