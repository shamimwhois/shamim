<?php

namespace App\Actions\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpdatePost
{
    public function __construct(
        protected HydratePostContent $hydrateContent,
        protected SyncPostTags $syncTags,
        protected PublishPost $publishPost,
        protected UnpublishPost $unpublishPost,
        protected ArchivePost $archivePost,
    ) {}

    /**
     * Persist authored changes to a post.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, int|string>|null  $tagIds
     */
    public function handle(Post $post, array $data, ?array $tagIds = null): Post
    {
        $body = array_key_exists('body', $data) ? (string) $data['body'] : $post->body;
        $excerpt = array_key_exists('excerpt', $data) ? $data['excerpt'] : $post->excerpt;

        $derived = $this->hydrateContent->handle([
            'body' => $body,
            'excerpt' => $excerpt,
        ]);

        $attempt = 0;

        while (true) {
            try {
                return DB::transaction(function () use ($post, $data, $body, $derived, $tagIds, $attempt): Post {
                    $post->fill([
                        'category_id' => array_key_exists('category_id', $data) ? $data['category_id'] : $post->category_id,
                        'title' => array_key_exists('title', $data) ? (string) $data['title'] : $post->title,
                        'body' => $body,
                        'excerpt' => $derived['excerpt'],
                        'meta_title' => array_key_exists('meta_title', $data) ? $data['meta_title'] : $post->meta_title,
                        'meta_description' => array_key_exists('meta_description', $data) ? $data['meta_description'] : $post->meta_description,
                        'og_image_url' => array_key_exists('og_image_url', $data) ? $data['og_image_url'] : $post->og_image_url,
                        'canonical_url' => array_key_exists('canonical_url', $data) ? $data['canonical_url'] : $post->canonical_url,
                    ]);

                    if (array_key_exists('slug', $data) && is_string($data['slug']) && trim($data['slug']) !== '') {
                        $normalized = Str::slug(trim($data['slug']));

                        if ($normalized !== '') {
                            $taken = $attempt > 0 || Post::query()
                                ->occupyingSlug($normalized)
                                ->whereKeyNot($post->getKey())
                                ->exists();

                            $post->slug = $taken
                                ? Post::generateUniqueSlug($normalized, $post->getKey())
                                : $normalized;
                        }
                    }

                    $forceAttributes = [
                        'body_html' => $derived['body_html'],
                        'body_text' => $derived['body_text'],
                        'word_count' => $derived['word_count'],
                        'reading_time' => $derived['reading_time'],
                    ];

                    if (array_key_exists('is_featured', $data)) {
                        $forceAttributes['is_featured'] = (bool) $data['is_featured'];
                    }

                    $post->forceFill($forceAttributes);
                    $post->save();

                    if ($tagIds !== null) {
                        $this->syncTags->handle($post, $tagIds);
                    }

                    if (array_key_exists('status', $data)) {
                        $status = $data['status'] instanceof PostStatus
                            ? $data['status']
                            : PostStatus::from((string) $data['status']);

                        if ($status !== $post->status) {
                            match ($status) {
                                PostStatus::Published => $this->publishPost->handle($post),
                                PostStatus::Draft => $this->unpublishPost->handle($post),
                                PostStatus::Archived => $this->archivePost->handle($post),
                            };
                        }
                    }

                    if (array_key_exists('published_at', $data) && $post->status === PostStatus::Published && $data['published_at'] !== null) {
                        $post->forceFill(['published_at' => $data['published_at']])->save();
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
}
