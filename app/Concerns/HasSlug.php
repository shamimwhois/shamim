<?php

namespace App\Concerns;

use App\Support\SqlLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @phpstan-require-extends Model
 */
trait HasSlug
{
    /**
     * Maximum length for the unsuffixed base slug, leaving room for `-999999`
     * within a standard VARCHAR(255) column.
     */
    private const int MAX_BASE_SLUG_LENGTH = 240;

    /**
     * Generate a slug that is unique for this model's table.
     *
     * Soft-deleted rows are included in the collision check when the model uses
     * SoftDeletes: `slug` carries a real UNIQUE index, so a slug only becomes
     * reusable once the row is permanently deleted.
     */
    public static function generateUniqueSlug(string $source, ?int $excludeId = null): string
    {
        $base = Str::slug($source) ?: 'untitled';

        if (strlen($base) > self::MAX_BASE_SLUG_LENGTH) {
            $base = rtrim(substr($base, 0, self::MAX_BASE_SLUG_LENGTH), '-') ?: 'untitled';
        }

        $query = static::query();

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            /** @phpstan-ignore method.notFound (withTrashed is supplied by SoftDeletes at runtime.) */
            $query->withTrashed();
        }

        $query->where(function (Builder $query) use ($base): void {
            $query->where('slug', $base);
            SqlLike::orWherePrefix($query, 'slug', $base.'-');
        });

        if ($excludeId !== null) {
            $query->whereKeyNot($excludeId);
        }

        /** @var list<string> $existing */
        $existing = $query->pluck('slug')
            ->filter(fn (mixed $slug): bool => is_string($slug))
            ->values()
            ->all();

        // Only suffix when the exact base slug is actually taken; sibling slugs
        // such as `laravel-tips` must never prevent using `laravel`.
        if (! in_array($base, $existing, true)) {
            return $base;
        }

        $highestSuffix = 0;
        $pattern = '/^'.preg_quote($base, '/').'-(\d+)$/';

        foreach ($existing as $slug) {
            if (preg_match($pattern, $slug, $matches) === 1) {
                $highestSuffix = max($highestSuffix, (int) $matches[1]);
            }
        }

        return $base.'-'.($highestSuffix + 1);
    }
}
