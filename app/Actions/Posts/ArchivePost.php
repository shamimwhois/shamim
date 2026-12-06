<?php

namespace App\Actions\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use Illuminate\Events\NullDispatcher;
use Illuminate\Support\Facades\DB;

class ArchivePost
{
    public function __construct(protected SyncTaxonomyCounts $syncCounts) {}

    /**
     * Archive the post, preserving its historical publish timestamp.
     */
    public function handle(Post $post): Post
    {
        if ($post->status === PostStatus::Archived) {
            return $post;
        }

        return DB::transaction(function () use ($post): Post {
            $post->forceFill(['status' => PostStatus::Archived])->save();

            if (! Post::getEventDispatcher() || Post::getEventDispatcher() instanceof NullDispatcher) {
                $this->syncCounts->handle($post);
            }

            return $post;
        });
    }
}
