<?php

namespace App\Models;

use App\Concerns\HasSlug;
use App\Support\ContentCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $role
 * @property string $metric
 * @property string $scale
 * @property string $summary
 * @property string $outcome
 * @property string|null $architecture_notes
 * @property array<int, string> $stack
 * @property string|null $live_url
 * @property string|null $repo_url
 * @property bool $is_featured
 * @property int $sort_order
 * @property bool $is_published
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'name',
    'slug',
    'role',
    'metric',
    'scale',
    'summary',
    'outcome',
    'architecture_notes',
    'stack',
    'live_url',
    'repo_url',
    'is_featured',
    'sort_order',
    'is_published',
])]
class PortfolioProject extends Model
{
    use HasSlug;

    protected static function booted(): void
    {
        static::saved(fn () => ContentCache::flush());
        static::deleted(fn () => ContentCache::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stack' => 'array',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
