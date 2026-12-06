<?php

use App\Actions\Posts\SyncTaxonomyCounts;
use App\Support\ContentCache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Console Commands & Scheduled Maintenance
|--------------------------------------------------------------------------
*/

Artisan::command('posts:recount', function (SyncTaxonomyCounts $syncCounts): int {
    $syncCounts->handleAll();
    ContentCache::flush();

    $this->info('Reconciled published post counters for all categories and tags and flushed content caches.');

    return 0;
})->purpose('Atomically recompute published post counts for every category and tag');

Artisan::command('cache:prune-database', function (): int {
    if (config('cache.default') !== 'database') {
        $this->info('Default cache store is not database; nothing to prune.');

        return 0;
    }

    $table = (string) config('cache.stores.database.table', 'cache');
    $lockTable = (string) config('cache.stores.database.lock_table', 'cache_locks');
    $now = time();

    $deleted = Schema::hasTable($table)
        ? DB::table($table)->where('expiration', '<=', $now)->delete()
        : 0;

    $deletedLocks = Schema::hasTable($lockTable)
        ? DB::table($lockTable)->where('expiration', '<=', $now)->delete()
        : 0;

    $this->info("Pruned {$deleted} expired cache entries and {$deletedLocks} expired locks.");

    return 0;
})->purpose('Delete expired rows from the database cache and cache_locks tables');

Schedule::command('posts:recount')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('cache:prune-database')->hourly()->withoutOverlapping();
Schedule::command('auth:clear-resets')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('queue:prune-failed', ['--hours' => 168])->daily()->withoutOverlapping();
