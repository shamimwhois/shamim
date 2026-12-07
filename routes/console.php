<?php

use App\Actions\Posts\SyncTaxonomyCounts;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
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

Artisan::command('orders:expire-stale', function (): int {
    $now = now();

    /** @var list<int> $expiredOrderIds */
    $expiredOrderIds = Order::query()
        ->where('status', OrderStatus::Pending)
        ->whereNotNull('expires_at')
        ->where('expires_at', '<=', $now)
        ->pluck('id')
        ->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
        ->filter(fn (int $id): bool => $id > 0)
        ->values()
        ->all();

    if ($expiredOrderIds === []) {
        $this->info('No expired pending orders found.');

        return 0;
    }

    $cancelledOrders = 0;
    $failedPayments = 0;

    DB::transaction(function () use ($expiredOrderIds, $now, &$cancelledOrders, &$failedPayments): void {
        $cancelledOrders = Order::query()
            ->whereIn('id', $expiredOrderIds)
            ->where('status', OrderStatus::Pending)
            ->update([
                'status' => OrderStatus::Cancelled->value,
                'cancelled_at' => $now,
                'updated_at' => $now,
            ]);

        $failedPayments = Payment::query()
            ->whereIn('order_id', $expiredOrderIds)
            ->where('status', PaymentStatus::Initiated)
            ->update([
                'status' => PaymentStatus::Failed->value,
                'failure_reason' => 'Order expired before payment was completed.',
                'updated_at' => $now,
            ]);
    });

    $this->info("Expired {$cancelledOrders} pending order(s) and marked {$failedPayments} stale payment(s) as failed.");

    return 0;
})->purpose('Cancel past-due unpaid pending orders and mark their initiated payments as failed');

Schedule::command('posts:recount')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('cache:prune-database')->hourly()->withoutOverlapping();
Schedule::command('orders:expire-stale')->hourly()->withoutOverlapping();
Schedule::command('auth:clear-resets')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('queue:prune-failed', ['--hours' => 168])->daily()->withoutOverlapping();
Schedule::command('ai:self-train', ['--trigger' => 'scheduled'])->dailyAt('04:15')->withoutOverlapping();
