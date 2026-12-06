<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Versioned public-content cache coordinator.
 *
 * Uses a monotonic version key so every public projection (RSS feed, sitemap,
 * site metrics, related posts, popular taxonomy) can be invalidated in O(1)
 * across every cache driver — including database and file drivers that do not
 * support cache tags — without storing serialized Eloquent models (which are
 * blocked by Laravel 13's `serializable_classes => false`).
 */
class ContentCache
{
    private const string VERSION_KEY = 'devfolio.content.version';

    /**
     * Get the current cache epoch version.
     */
    public static function version(): int
    {
        $version = Cache::get(self::VERSION_KEY);

        if (is_int($version) && $version > 0) {
            return $version;
        }

        Cache::forever(self::VERSION_KEY, 1);

        return 1;
    }

    /**
     * Build a version-scoped, canonical-URL-scoped cache key.
     *
     * Scoping by canonical `app.url` prevents Host-header cache poisoning from
     * sharing cached XML/URLs across mismatched hosts or schemes.
     */
    public static function key(string $name): string
    {
        $origin = hash('xxh128', (string) config('app.url', 'http://localhost').'|'.app()->getLocale());

        return sprintf('devfolio.v%d.%s.%s', self::version(), $origin, $name);
    }

    /**
     * Remember a scalar/array/string payload using stale-while-revalidate when
     * supported, protecting against cache stampedes on cold keys.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function flexible(string $name, int $freshSeconds, int $staleSeconds, Closure $callback): mixed
    {
        return Cache::flexible(self::key($name), [$freshSeconds, $staleSeconds], $callback);
    }

    /**
     * Invalidate all cached public content projections immediately.
     */
    public static function flush(): void
    {
        $next = self::version() + 1;
        Cache::forever(self::VERSION_KEY, $next);
    }
}
