<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Assistant\HandleTelegramWebhook;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Console\Command;

/**
 * Pull inbound Telegram Admin replies & inline button callbacks via `getUpdates`.
 * Ideal for local HTTP development (`php artisan telegram:poll`) or cron fallback.
 */
class PollTelegramUpdatesCommand extends Command
{
    protected $signature = 'telegram:poll
        {--once : Fetch pending updates once and exit immediately}
        {--interval=3 : Seconds between polling iterations when running continuously}
        {--max-iterations=0 : Stop after N iterations (0 = run indefinitely)}';

    protected $description = 'Sync inbound Telegram Admin replies and inline button actions into live visitor conversations';

    public function handle(TelegramBotService $telegram, HandleTelegramWebhook $webhookHandler): int
    {
        $once = (bool) $this->option('once');
        $interval = max(1, min(30, (int) $this->option('interval')));
        $maxIterations = max(0, (int) $this->option('max-iterations'));

        if ($once) {
            $res = $telegram->syncUpdates($webhookHandler);
            if (! $res['ok']) {
                $this->error('Telegram sync failed: '.($res['error'] ?? 'Unknown error'));

                return self::FAILURE;
            }

            $this->info(sprintf(
                'Telegram sync complete: %d update(s) processed (%d admin replies, %d button callbacks).',
                $res['processed'],
                $res['replies'],
                $res['callbacks'],
            ));

            return self::SUCCESS;
        }

        $this->info("Listening for Telegram Admin replies every {$interval}s (Ctrl+C to stop)...");

        $iteration = 0;
        while ($maxIterations === 0 || $iteration < $maxIterations) {
            $iteration++;
            $res = $telegram->syncUpdates($webhookHandler);
            if (! $res['ok']) {
                $this->warn('Poll warning: '.($res['error'] ?? 'Unknown error'));
            } elseif ($res['processed'] > 0) {
                $this->line(sprintf(
                    '[%s] Synced %d update(s): %s',
                    now()->format('H:i:s'),
                    $res['processed'],
                    implode(', ', $res['actions']),
                ));
            }
            sleep($interval);
        }

        return self::SUCCESS;
    }
}
