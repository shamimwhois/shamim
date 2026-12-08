<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Real-time persistent notification for Admin & Client users across Web and Native Android
 * (in-app popups, bell center, and Android push channels).
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property string $severity
 * @property string $title
 * @property string $body
 * @property string|null $action_route
 * @property array<string, mixed>|null $action_payload
 * @property Carbon|null $read_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UserNotification extends Model
{
    public const string TYPE_CHAT_MESSAGE = 'chat_message';

    public const string TYPE_MEMBER_CHAT_JOINED = 'member_chat_joined';

    public const string TYPE_HUMAN_HANDOFF = 'human_handoff';

    public const string TYPE_ADMIN_REPLY = 'admin_reply';

    public const string TYPE_NEW_INQUIRY = 'new_inquiry';

    public const string TYPE_NEW_REVIEW = 'new_review';

    public const string TYPE_NEW_ORDER = 'new_order';

    public const string TYPE_PAYMENT_VERIFIED = 'payment_verified';

    public const string TYPE_SYSTEM = 'system';

    public const string SEVERITY_INFO = 'info';

    public const string SEVERITY_SUCCESS = 'success';

    public const string SEVERITY_WARNING = 'warning';

    public const string SEVERITY_URGENT = 'urgent';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'type',
        'severity',
        'title',
        'body',
        'action_route',
        'action_payload',
        'read_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action_payload' => 'array',
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'severity' => $this->severity,
            'title' => $this->title,
            'body' => $this->body,
            'action_route' => $this->action_route,
            'action_payload' => is_array($this->action_payload) ? $this->action_payload : [],
            'is_read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
