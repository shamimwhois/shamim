<?php

namespace App\Models;

use App\Support\ContentCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $route_key
 * @property string $title
 * @property string $description
 * @property string|null $keywords
 * @property string $og_type
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'route_key',
    'title',
    'description',
    'keywords',
    'og_type',
])]
class SeoPage extends Model
{
    protected static function booted(): void
    {
        static::saved(fn () => ContentCache::flush());
        static::deleted(fn () => ContentCache::flush());
    }
}
