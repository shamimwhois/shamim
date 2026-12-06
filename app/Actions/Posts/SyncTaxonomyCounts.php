<?php

namespace App\Actions\Posts;

use App\Enums\PostStatus;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;

/**
 * Atomically reconciles denormalised published-post counters on categories and tags.
 *
 * Uses single atomic SQL correlated-subquery UPDATEs rather than PHP read-then-write
 * loops so concurrent publish/unpublish transitions cannot suffer lost updates and
 * full corpus reconciliation runs in O(1) queries.
 */
class SyncTaxonomyCounts
{
    /**
     * Recount published posts for the post's current (and optional previous)
     * category and each of its tags.
     *
     * @param  list<int>  $extraTagIds
     */
    public function handle(Post $post, ?int $previousCategoryId = null, array $extraTagIds = []): void
    {
        $categoryIds = array_values(array_unique(array_filter(
            [$post->category_id, $previousCategoryId],
            fn (?int $id): bool => $id !== null,
        )));

        /** @var list<int> $attachedTagIds */
        $attachedTagIds = DB::table('post_tag')
            ->where('post_id', $post->id)
            ->pluck('tag_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $tagIds = array_values(array_unique([...$attachedTagIds, ...$extraTagIds]));

        $this->recountByIds($categoryIds, $tagIds);
    }

    /**
     * Atomically recount specific category and tag IDs.
     *
     * @param  list<int>  $categoryIds
     * @param  list<int>  $tagIds
     */
    public function recountByIds(array $categoryIds, array $tagIds): void
    {
        $published = PostStatus::Published->value;

        if ($categoryIds !== []) {
            Category::query()
                ->whereIn('id', $categoryIds)
                ->update([
                    'posts_count' => DB::raw(
                        "(SELECT COUNT(*) FROM posts WHERE posts.category_id = categories.id AND posts.status = '{$published}' AND posts.published_at IS NOT NULL AND posts.deleted_at IS NULL)"
                    ),
                ]);
        }

        if ($tagIds !== []) {
            Tag::query()
                ->whereIn('id', $tagIds)
                ->update([
                    'posts_count' => DB::raw(
                        "(SELECT COUNT(*) FROM post_tag INNER JOIN posts ON posts.id = post_tag.post_id WHERE post_tag.tag_id = tags.id AND posts.status = '{$published}' AND posts.published_at IS NOT NULL AND posts.deleted_at IS NULL)"
                    ),
                ]);
        }
    }

    /**
     * Atomically recount every category and tag in two SQL queries.
     */
    public function handleAll(): void
    {
        $published = PostStatus::Published->value;

        Category::query()->update([
            'posts_count' => DB::raw(
                "(SELECT COUNT(*) FROM posts WHERE posts.category_id = categories.id AND posts.status = '{$published}' AND posts.published_at IS NOT NULL AND posts.deleted_at IS NULL)"
            ),
        ]);

        Tag::query()->update([
            'posts_count' => DB::raw(
                "(SELECT COUNT(*) FROM post_tag INNER JOIN posts ON posts.id = post_tag.post_id WHERE post_tag.tag_id = tags.id AND posts.status = '{$published}' AND posts.published_at IS NOT NULL AND posts.deleted_at IS NULL)"
            ),
        ]);
    }
}
