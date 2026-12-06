<?php

namespace App\Models;

use App\Concerns\HasSlug;
use App\Support\ContentCache;
use Carbon\CarbonImmutable;
use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int $posts_count
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Post> $posts
 */
#[Fillable(['name', 'slug'])]
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory, HasSlug;

    protected static function booted(): void
    {
        static::saved(function (): void {
            ContentCache::flush();
        });

        static::deleted(function (): void {
            ContentCache::flush();
        });
    }

    /**
     * Get the attribute used for route model binding.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Get the posts carrying this tag.
     *
     * @return BelongsToMany<Post, $this, PostTag, 'pivot'>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class)->using(PostTag::class);
    }

    /**
     * Scope to tags used by at least one published post, ordered by popularity.
     *
     * @param  Builder<$this>  $query
     */
    public function scopePopular(Builder $query): void
    {
        $query->where('posts_count', '>', 0)
            ->orderByDesc('posts_count')
            ->orderBy('name');
    }
}
