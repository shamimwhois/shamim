<?php

namespace App\Models;

use App\Concerns\HasSlug;
use App\Enums\AccountPermission;
use App\Enums\CommentStatus;
use App\Enums\PostStatus;
use App\Support\SqlLike;
use Carbon\CarbonImmutable;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $category_id
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $og_image_url
 * @property string|null $canonical_url
 * @property string $body
 * @property string|null $body_html
 * @property string|null $body_text
 * @property PostStatus $status
 * @property bool $is_featured
 * @property int $reading_time
 * @property int $word_count
 * @property int $view_count
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read User $user
 * @property-read Category|null $category
 * @property-read Collection<int, Tag> $tags
 * @property-read Collection<int, Comment> $comments
 * @property-read Collection<int, Comment> $approvedComments
 */
#[Fillable([
    'category_id',
    'title',
    'slug',
    'excerpt',
    'meta_title',
    'meta_description',
    'og_image_url',
    'canonical_url',
    'body',
])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, HasSlug, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'is_featured' => 'boolean',
            'reading_time' => 'integer',
            'word_count' => 'integer',
            'view_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Get the attribute used for route model binding.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Get the post's author.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * Get the post's primary category.
     *
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the tags applied to the post.
     *
     * @return BelongsToMany<Tag, $this, PostTag, 'pivot'>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->using(PostTag::class);
    }

    /**
     * Get every comment on the post, including unmoderated ones.
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Get the publicly visible comments for the post, oldest first.
     *
     * @return HasMany<Comment, $this>
     */
    public function approvedComments(): HasMany
    {
        return $this->comments()
            ->where('status', CommentStatus::Approved)
            ->oldest();
    }

    /**
     * Scope to summary/card columns, avoiding fetching three `longText` body
     * columns (`body`, `body_html`, `body_text`) on listing surfaces.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function cardColumns(Builder $query): void
    {
        $query->select([
            'id',
            'user_id',
            'category_id',
            'title',
            'slug',
            'excerpt',
            'meta_title',
            'meta_description',
            'og_image_url',
            'canonical_url',
            'status',
            'is_featured',
            'reading_time',
            'word_count',
            'view_count',
            'published_at',
            'created_at',
            'updated_at',
            'deleted_at',
        ]);
    }

    /**
     * Scope to posts visible on public surfaces (respecting scheduled publish times).
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', PostStatus::Published)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Scope to posts flagged as featured.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function featured(Builder $query): void
    {
        $query->where('is_featured', true);
    }

    /**
     * Scope to posts ordered by publish date, newest first.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function recent(Builder $query): void
    {
        $query->orderByDesc('published_at')->orderByDesc('id');
    }

    /**
     * Scope to any post (including drafts, published, archived, and trashed)
     * occupying a slug in the UNIQUE index.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function occupyingSlug(Builder $query, string $slug): void
    {
        $query->withTrashed()->where('slug', $slug);
    }

    /**
     * Scope to posts matching a free-text term case-insensitively across
     * SQLite, MySQL, and PostgreSQL.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        SqlLike::whereContains($query, ['title', 'excerpt', 'body_text'], $term);
    }

    /**
     * Scope to posts in the given category slug.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function inCategory(Builder $query, string $categorySlug): void
    {
        $query->whereHas('category', fn (Builder $query) => $query->where('slug', $categorySlug));
    }

    /**
     * Scope to posts carrying the given tag slug.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function withTag(Builder $query, string $tagSlug): void
    {
        $query->whereHas('tags', fn (Builder $query) => $query->where('slug', $tagSlug));
    }

    /**
     * Scope to posts authored by the given user.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function authoredBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id);
    }

    /**
     * Determine whether the post is publicly readable.
     */
    public function isPublished(): bool
    {
        return $this->status === PostStatus::Published && $this->published_at !== null;
    }

    /**
     * Determine whether the post is visible to the given user.
     */
    public function isVisibleTo(?User $user): bool
    {
        if ($this->isPublished()) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $this->user_id === $user->id
            || $user->hasPermission(AccountPermission::UpdateAnyPost);
    }

    /**
     * Get the reading-time label, e.g. "6 min read".
     */
    public function readingTimeLabel(): string
    {
        return $this->reading_time.' min read';
    }
}
