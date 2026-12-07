<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Private, scanned client documentation uploaded into an AI Brain conversation.
 *
 * @property int $id
 * @property string $public_id
 * @property int $conversation_id
 * @property int|null $message_id
 * @property string $original_name
 * @property string $stored_disk
 * @property string $stored_path
 * @property string $detected_mime
 * @property string $extension
 * @property int $size_bytes
 * @property string $sha256_hash
 * @property string|null $extracted_text
 * @property string $scan_status
 * @property int $injection_risk_score
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AiConversation $conversation
 * @property-read AiMessage|null $message
 */
#[Fillable([
    'conversation_id',
    'message_id',
    'original_name',
    'stored_disk',
    'stored_path',
    'detected_mime',
    'extension',
    'size_bytes',
    'sha256_hash',
    'extracted_text',
    'scan_status',
    'injection_risk_score',
])]
class AiAttachment extends Model
{
    public const string SCAN_CLEAN = 'clean';

    public const string SCAN_QUARANTINED = 'quarantined';

    protected static function booted(): void
    {
        static::creating(static function (self $attachment): void {
            if (! filled($attachment->public_id)) {
                $attachment->public_id = (string) Str::ulid();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'injection_risk_score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AiConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    /**
     * @return BelongsTo<AiMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'message_id');
    }

    /**
     * Safe metadata projection (never leaks private storage path or raw disk internals).
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(bool $includeAdminDownload = false): array
    {
        $data = [
            'public_id' => $this->public_id,
            'original_name' => $this->original_name,
            'detected_mime' => $this->detected_mime,
            'extension' => $this->extension,
            'size_bytes' => $this->size_bytes,
            'sha256_short' => substr($this->sha256_hash, 0, 12),
            'has_extracted_text' => filled($this->extracted_text),
            'scan_status' => $this->scan_status,
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        if ($includeAdminDownload) {
            $data['injection_risk_score'] = $this->injection_risk_score;
            $data['download_url'] = '/api/v1/admin/automation/attachments/'.$this->public_id.'/download';
            $data['excerpt'] = filled($this->extracted_text)
                ? mb_strimwidth((string) $this->extracted_text, 0, 240, '…')
                : null;
        }

        return $data;
    }
}
