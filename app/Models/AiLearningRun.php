<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail of autonomous and manual AI Brain self-training distillation runs.
 *
 * @property int $id
 * @property string $trigger_type
 * @property int $conversations_scanned
 * @property int $entries_created
 * @property int $entries_updated
 * @property int $quarantined_count
 * @property string|null $provider_name
 * @property string|null $model_name
 * @property string|null $summary
 * @property int $duration_ms
 * @property int|null $triggered_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'trigger_type',
    'conversations_scanned',
    'entries_created',
    'entries_updated',
    'quarantined_count',
    'provider_name',
    'model_name',
    'summary',
    'duration_ms',
    'triggered_by',
])]
class AiLearningRun extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conversations_scanned' => 'integer',
            'entries_created' => 'integer',
            'entries_updated' => 'integer',
            'quarantined_count' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    /**
     * @return array<string, mixed>
     */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'trigger_type' => $this->trigger_type,
            'conversations_scanned' => $this->conversations_scanned,
            'entries_created' => $this->entries_created,
            'entries_updated' => $this->entries_updated,
            'quarantined_count' => $this->quarantined_count,
            'provider_name' => $this->provider_name,
            'model_name' => $this->model_name,
            'summary' => $this->summary,
            'duration_ms' => $this->duration_ms,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
