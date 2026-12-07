<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AiBrain\AiBrainSelfLearningService;
use Illuminate\Console\Command;

/**
 * Scheduled / CLI trigger for the Autonomous AI Brain self-training distillation cycle.
 */
class RunAiSelfTrainingCommand extends Command
{
    protected $signature = 'ai:self-train {--trigger=scheduled : Trigger label (scheduled|manual)}';

    protected $description = 'Run the AI Brain self-learning distillation cycle with anti-poisoning quarantine.';

    public function handle(AiBrainSelfLearningService $learning): int
    {
        $trigger = (string) $this->option('trigger');
        $run = $learning->runSelfTrainingCycle(in_array($trigger, ['scheduled', 'manual'], true) ? $trigger : 'scheduled');

        $this->info($run->summary ?? 'AI Brain self-training completed.');

        return self::SUCCESS;
    }
}
