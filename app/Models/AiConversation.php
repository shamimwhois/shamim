<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $public_id
 * @property string $session_token_hash
 * @property int|null $user_id
 * @property string|null $visitor_name
 * @property string|null $visitor_email
 * @property string|null $visitor_company
 * @property string $project_type
 * @property string|null $budget_range
 * @property string|null $timeline
 * @property string $status
 * @property string|null $handoff_reason
 * @property CarbonImmutable|null $handoff_requested_at
 * @property CarbonImmutable|null $handoff_approved_at
 * @property string|null $telegram_chat_id
 * @property int|null $telegram_thread_message_id
 * @property int|null $contact_inquiry_id
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read ContactInquiry|null $inquiry
 * @property-read Collection<int, AiMessage> $messages
 */
#[Fillable([
    'visitor_name',
    'visitor_email',
    'visitor_company',
    'project_type',
    'budget_range',
    'timeline',
    'status',
    'handoff_reason',
])]
class AiConversation extends Model
{
    public const string STATUS_AI_ACTIVE = 'ai_active';

    public const string STATUS_AWAITING_PERMISSION = 'awaiting_handoff_permission';

    public const string STATUS_HUMAN_HANDOFF = 'human_handoff';

    public const string STATUS_RESOLVED = 'resolved';

    public const string STATUS_CLOSED = 'closed';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_AI_ACTIVE,
        self::STATUS_AWAITING_PERMISSION,
        self::STATUS_HUMAN_HANDOFF,
        self::STATUS_RESOLVED,
        self::STATUS_CLOSED,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $conversation): void {
            if (! filled($conversation->public_id)) {
                $conversation->public_id = (string) Str::ulid();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'handoff_requested_at' => 'immutable_datetime',
            'handoff_approved_at' => 'immutable_datetime',
            'last_message_at' => 'immutable_datetime',
            'telegram_thread_message_id' => 'integer',
        ];
    }

    public function shortRef(): string
    {
        return 'CONV-'.strtoupper(substr($this->public_id, -6));
    }

    public function matchesSessionToken(string $plainToken): bool
    {
        if ($plainToken === '' || $this->session_token_hash === '') {
            return false;
        }

        return hash_equals($this->session_token_hash, hash('sha256', $plainToken));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<ContactInquiry, $this>
     */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(ContactInquiry::class, 'contact_inquiry_id');
    }

    /**
     * @return HasMany<AiMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id')->orderBy('id');
    }
}
