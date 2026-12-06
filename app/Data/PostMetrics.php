<?php

namespace App\Data;

use App\Enums\CommentStatus;
use App\Enums\PostStatus;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Builder;

/**
 * Aggregate content metrics for the public site and author dashboard.
 *
 * Collapses metrics into two conditional-aggregation SQL queries without
 * loading post IDs into PHP memory (`pluck('id')` + `WHERE IN`), eliminating
 * bind-limit crashes at scale.
 */
readonly class PostMetrics
{
    public function __construct(
        public int $totalPosts,
        public int $publishedPosts,
        public int $draftPosts,
        public int $archivedPosts,
        public int $totalViews,
        public int $totalComments,
        public int $pendingComments,
    ) {}

    /**
     * Build the metrics for a given author.
     */
    public static function forAuthor(User $author): self
    {
        return self::fromScope($author->id, publishedOnly: false);
    }

    public static function forAll(): self
    {
        return self::fromScope(null, publishedOnly: false);
    }

    /**
     * Build cached metrics across published site content for public surfaces.
     *
     * Only published posts and approved comments are counted so visitors never
     * see totals influenced by drafts, archived posts, or unmoderated comments.
     */
    public static function forSite(): self
    {
        /** @var array{totalPosts: int, publishedPosts: int, draftPosts: int, archivedPosts: int, totalViews: int, totalComments: int, pendingComments: int} $raw */
        $raw = ContentCache::flexible('site.metrics', 300, 1800, function (): array {
            $metrics = self::fromScope(authorId: null, publishedOnly: true);

            return [
                'totalPosts' => $metrics->totalPosts,
                'publishedPosts' => $metrics->publishedPosts,
                'draftPosts' => $metrics->draftPosts,
                'archivedPosts' => $metrics->archivedPosts,
                'totalViews' => $metrics->totalViews,
                'totalComments' => $metrics->totalComments,
                'pendingComments' => $metrics->pendingComments,
            ];
        });

        return new self(
            totalPosts: $raw['totalPosts'],
            publishedPosts: $raw['publishedPosts'],
            draftPosts: $raw['draftPosts'],
            archivedPosts: $raw['archivedPosts'],
            totalViews: $raw['totalViews'],
            totalComments: $raw['totalComments'],
            pendingComments: $raw['pendingComments'],
        );
    }

    /**
     * Compute aggregate metrics in two set-based SQL queries.
     */
    protected static function fromScope(?int $authorId, bool $publishedOnly): self
    {
        $published = PostStatus::Published->value;
        $draft = PostStatus::Draft->value;
        $archived = PostStatus::Archived->value;

        /** @var object{total_posts: int|string|null, published_posts: int|string|null, draft_posts: int|string|null, archived_posts: int|string|null, total_views: int|string|null}|null $postRow */
        $postRow = Post::query()
            ->when($authorId !== null, fn (Builder $q) => $q->where('user_id', $authorId))
            ->when($publishedOnly, fn (Builder $q) => $q->published())
            ->toBase()
            ->selectRaw(
                'COUNT(*) as total_posts, '
                .'SUM(CASE WHEN status = ? AND published_at IS NOT NULL THEN 1 ELSE 0 END) as published_posts, '
                .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as draft_posts, '
                .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as archived_posts, '
                .'COALESCE(SUM(view_count), 0) as total_views',
                [$published, $draft, $archived],
            )
            ->first();

        $commentQuery = Comment::query()
            ->join('posts', 'posts.id', '=', 'comments.post_id')
            ->whereNull('posts.deleted_at')
            ->when($authorId !== null, fn (Builder $q) => $q->where('posts.user_id', $authorId))
            ->when($publishedOnly, function (Builder $q) use ($published): void {
                $q->where('posts.status', $published)
                    ->whereNotNull('posts.published_at')
                    ->where('comments.status', CommentStatus::Approved->value);
            });

        /** @var object{total_comments: int|string|null, pending_comments: int|string|null}|null $commentRow */
        $commentRow = $commentQuery
            ->toBase()
            ->selectRaw(
                'COUNT(*) as total_comments, '
                .'SUM(CASE WHEN comments.status = ? THEN 1 ELSE 0 END) as pending_comments',
                [CommentStatus::Pending->value],
            )
            ->first();

        return new self(
            totalPosts: (int) ($postRow->total_posts ?? 0),
            publishedPosts: (int) ($postRow->published_posts ?? 0),
            draftPosts: (int) ($postRow->draft_posts ?? 0),
            archivedPosts: (int) ($postRow->archived_posts ?? 0),
            totalViews: (int) ($postRow->total_views ?? 0),
            totalComments: (int) ($commentRow->total_comments ?? 0),
            pendingComments: $publishedOnly ? 0 : (int) ($commentRow->pending_comments ?? 0),
        );
    }
}
