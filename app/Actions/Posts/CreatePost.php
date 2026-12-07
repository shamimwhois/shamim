<?php

namespace App\Actions\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreatePost
{
    public function __construct(
        protected HydratePostContent $hydrateContent,
        protected SyncPostTags $syncTags,
        protected PublishPost $publishPost,
        protected ArchivePost $archivePost,
    ) {}

    /**
     * Create a post for the given author.
     *
     * Retries once with a freshly generated unique slug if a concurrent write
     * wins the slug race on the database UNIQUE constraint.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, int|string>  $tagIds
     */
    public function handle(User $author, array $data, array $tagIds = []): Post
    {
        $title = (string) ($data['title'] ?? '');
        $body = (string) ($data['body'] ?? '');
        $requestedSlug = isset($data['slug']) && is_string($data['slug']) ? $data['slug'] : null;

        $derived = $this->hydrateContent->handle([
            'body' => $body,
            'excerpt' => $data['excerpt'] ?? null,
        ]);

        $requestedStatus = ($data['status'] ?? null) instanceof PostStatus
            ? $data['status']
            : PostStatus::from((string) ($data['status'] ?? PostStatus::Draft->value));

        $attempt = 0;

        while (true) {
            try {
                return DB::transaction(function () use ($author, $data, $title, $body, $requestedSlug, $derived, $requestedStatus, $tagIds, $attempt): Post {
                    $slug = $attempt === 0
                        ? $this->resolveSlug($requestedSlug, $title)
                        : Post::generateUniqueSlug($requestedSlug ?: $title);

                    $post = new Post;

                    $post->fill([
                        'category_id' => $data['category_id'] ?? null,
                        'title' => $title,
                        'body' => $body,
                        'slug' => $slug,
                        'excerpt' => $derived['excerpt'],
                        'meta_title' => $data['meta_title'] ?? null,
                        'meta_description' => $data['meta_description'] ?? null,
                        'og_image_url' => $data['og_image_url'] ?? null,
                        'canonical_url' => $data['canonical_url'] ?? null,
                    ]);

                    $post->forceFill([
                        'user_id' => $author->id,
                        'status' => PostStatus::Draft,
                        'is_featured' => (bool) ($data['is_featured'] ?? false),
                        'published_at' => null,
                        'body_html' => $derived['body_html'],
                        'body_text' => $derived['body_text'],
                        'word_count' => $derived['word_count'],
                        'reading_time' => $derived['reading_time'],
                    ]);

                    $post->save();

                    $this->syncTags->handle($post, $tagIds);

                    if ($requestedStatus === PostStatus::Published) {
                        $this->publishPost->handle($post);
                        if (! empty($data['published_at'])) {
                            $post->forceFill(['published_at' => $data['published_at']])->save();
                        }
                    } elseif ($requestedStatus === PostStatus::Archived) {
                        $this->archivePost->handle($post);
                    }

                    return $post->refresh();
                });
            } catch (UniqueConstraintViolationException $e) {
                $attempt++;

                if ($attempt >= 2) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Choose the slug to persist, checking every existing row (including
     * published, archived, draft, and soft-deleted posts) so it never collides
     * with the UNIQUE index.
     */
    protected function resolveSlug(?string $requested, string $title): string
    {
        $normalized = Str::slug(trim((string) $requested));

        if ($normalized === '') {
            return Post::generateUniqueSlug($title);
        }

        $taken = Post::query()->occupyingSlug($normalized)->exists();

        return $taken ? Post::generateUniqueSlug($normalized) : $normalized;
    }
}
