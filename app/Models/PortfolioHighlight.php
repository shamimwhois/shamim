<?php

namespace App\Models;

use App\Support\ContentCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Dynamic portfolio highlight items keyed by `kind`:
 * `stat` | `standard` | `why_hire` | `impact_step` | `principle` | `faq`.
 *
 * @property int $id
 * @property string $kind
 * @property string|null $badge
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $summary
 * @property string|null $details
 * @property string|null $metric
 * @property int $sort_order
 * @property bool $is_published
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'kind',
    'badge',
    'title',
    'subtitle',
    'summary',
    'details',
    'metric',
    'sort_order',
    'is_published',
])]
class PortfolioHighlight extends Model
{
    public const string KIND_STAT = 'stat';

    public const string KIND_STANDARD = 'standard';

    public const string KIND_WHY_HIRE = 'why_hire';

    public const string KIND_IMPACT_STEP = 'impact_step';

    public const string KIND_PRINCIPLE = 'principle';

    public const string KIND_FAQ = 'faq';

    public const string KIND_ECOSYSTEM = 'ecosystem';

    /** @var list<string> */
    public const array KINDS = [
        self::KIND_STAT,
        self::KIND_STANDARD,
        self::KIND_WHY_HIRE,
        self::KIND_IMPACT_STEP,
        self::KIND_PRINCIPLE,
        self::KIND_FAQ,
        self::KIND_ECOSYSTEM,
    ];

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
            'sort_order' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofKind(Builder $query, string $kind): void
    {
        $query->where('kind', $kind);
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
