<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $conversation_id
 * @property string $sender_type
 * @property string|null $sender_name
 * @property string $body
 * @property array<int, array{tool: string, summary?: string}>|null $tool_calls
 * @property bool $suggests_human_handoff
 * @property string|null $feedback
 * @property string|null $feedback_note
 * @property int|null $telegram_message_id
 * @property CarbonImmutable|null $created_at
 * @property-read AiConversation $conversation
 */
#[Fillable([
    'conversation_id',
    'sender_type',
    'sender_name',
    'body',
    'tool_calls',
    'suggests_human_handoff',
    'feedback',
    'feedback_note',
    'telegram_message_id',
])]
class AiMessage extends Model
{
    public const UPDATED_AT = null;

    public const string SENDER_VISITOR = 'visitor';

    public const string SENDER_AI = 'ai_agent';

    public const string SENDER_ADMIN = 'human_admin';

    public const string SENDER_SYSTEM = 'system';

    public const string FEEDBACK_HELPFUL = 'helpful';

    public const string FEEDBACK_UNHELPFUL = 'unhelpful';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tool_calls' => 'array',
            'suggests_human_handoff' => 'boolean',
            'telegram_message_id' => 'integer',
            'created_at' => 'immutable_datetime',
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
     * @return HasMany<AiAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(AiAttachment::class, 'message_id');
    }
}
