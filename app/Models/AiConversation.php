<?php

declare(strict_types=1);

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
 * @property string $mode
 * @property string $locale
 * @property string $intake_stage
 * @property array<string, mixed>|null $intake_data
 * @property int $lead_score
 * @property string|null $support_topic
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
 * @property bool $visitor_is_online
 * @property CarbonImmutable|null $visitor_last_seen_at
 * @property CarbonImmutable|null $admin_notified_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read ContactInquiry|null $inquiry
 * @property-read Collection<int, AiMessage> $messages
 * @property-read Collection<int, AiAttachment> $attachments
 */
#[Fillable([
    'visitor_name',
    'visitor_email',
    'visitor_company',
    'project_type',
    'mode',
    'locale',
    'intake_stage',
    'intake_data',
    'lead_score',
    'support_topic',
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

    public const string MODE_GENERAL = 'general';

    public const string MODE_DISCOVERY = 'discovery';

    public const string MODE_INTAKE = 'intake';

    public const string MODE_SUPPORT = 'support';

    public const string MODE_HIRING = 'hiring';

    public const string MODE_HANDOFF = 'handoff';

    public const string LOCALE_EN = 'en';

    public const string LOCALE_BN = 'bn';

    public const string LOCALE_BANGLISH = 'banglish';

    public const string STAGE_IDLE = 'idle';

    public const string STAGE_PROJECT_DISCOVERY = 'project_discovery';

    public const string STAGE_REQUIREMENTS_SCOPE = 'requirements_scope';

    public const string STAGE_PLATFORM_AND_SCALE = 'platform_and_scale';

    public const string STAGE_TIMELINE_AND_BUDGET = 'timeline_and_budget';

    public const string STAGE_CLIENT_CONTACT = 'client_contact';

    public const string STAGE_PROPOSAL_READY = 'proposal_ready';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_AI_ACTIVE,
        self::STATUS_AWAITING_PERMISSION,
        self::STATUS_HUMAN_HANDOFF,
        self::STATUS_RESOLVED,
        self::STATUS_CLOSED,
    ];

    /** @var list<string> */
    public const array MODES = [
        self::MODE_GENERAL,
        self::MODE_DISCOVERY,
        self::MODE_INTAKE,
        self::MODE_SUPPORT,
        self::MODE_HIRING,
        self::MODE_HANDOFF,
    ];

    /** @var list<string> */
    public const array STAGES = [
        self::STAGE_IDLE,
        self::STAGE_PROJECT_DISCOVERY,
        self::STAGE_REQUIREMENTS_SCOPE,
        self::STAGE_PLATFORM_AND_SCALE,
        self::STAGE_TIMELINE_AND_BUDGET,
        self::STAGE_CLIENT_CONTACT,
        self::STAGE_PROPOSAL_READY,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $conversation): void {
            if (! filled($conversation->public_id)) {
                $conversation->public_id = (string) Str::ulid();
            }
            if (! filled($conversation->mode)) {
                $conversation->mode = self::MODE_GENERAL;
            }
            if (! filled($conversation->locale)) {
                $conversation->locale = self::LOCALE_EN;
            }
            if (! filled($conversation->intake_stage)) {
                $conversation->intake_stage = self::STAGE_IDLE;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'intake_data' => 'array',
            'lead_score' => 'integer',
            'handoff_requested_at' => 'immutable_datetime',
            'handoff_approved_at' => 'immutable_datetime',
            'last_message_at' => 'immutable_datetime',
            'visitor_is_online' => 'boolean',
            'visitor_last_seen_at' => 'immutable_datetime',
            'admin_notified_at' => 'immutable_datetime',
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

    public function hasCustomerInfo(): bool
    {
        return $this->user_id !== null
            || (
                filled($this->visitor_name)
                && filled($this->visitor_email)
                && filter_var((string) $this->visitor_email, FILTER_VALIDATE_EMAIL) !== false
            );
    }

    public function isAuthenticatedMember(): bool
    {
        return $this->user_id !== null;
    }

    public function isVisitorCurrentlyOnline(): bool
    {
        if (! $this->visitor_is_online) {
            return false;
        }

        $seen = $this->visitor_last_seen_at ?? $this->last_message_at;
        if ($seen === null) {
            return false;
        }

        return $seen->greaterThanOrEqualTo(now()->subMinutes(5));
    }

    public function clientPhone(): ?string
    {
        /** @var array<string, mixed> $data */
        $data = is_array($this->intake_data) ? $this->intake_data : [];
        $phone = isset($data['client_phone']) && is_string($data['client_phone'])
            ? trim($data['client_phone'])
            : '';

        return $phone !== '' ? $phone : null;
    }

    /**
     * Normalized intake progress snapshot for frontend stepper & admin inbox cards.
     *
     * @return array{
     *     stage: string,
     *     stage_label: string,
     *     completed_steps: int,
     *     total_steps: int,
     *     percent: int,
     *     lead_score: int,
     *     missing_fields: list<string>,
     *     proposal_ready: bool,
     *     brief_submitted: bool
     * }
     */
    public function intakeProgress(): array
    {
        /** @var array<string, mixed> $data */
        $data = is_array($this->intake_data) ? $this->intake_data : [];

        $hasCategory = filled($data['project_category'] ?? null);
        $hasScope = filled($data['business_goal'] ?? null)
            || (is_array($data['features'] ?? null) && count($data['features']) > 0);
        $hasPlatform = filled($data['platform'] ?? null);
        $hasBudgetOrTime = filled($this->timeline)
            || filled($this->budget_range)
            || filled($data['timeline'] ?? null)
            || filled($data['budget_range'] ?? null);
        $hasContact = $this->hasCustomerInfo();

        $completedSteps = ($hasCategory ? 1 : 0)
            + ($hasScope ? 1 : 0)
            + ($hasPlatform ? 1 : 0)
            + ($hasBudgetOrTime ? 1 : 0)
            + ($hasContact ? 1 : 0);

        $missing = [];
        if (! $hasCategory) {
            $missing[] = 'project_category';
        }
        if (! $hasScope) {
            $missing[] = 'requirements_scope';
        }
        if (! $hasPlatform) {
            $missing[] = 'platform';
        }
        if (! $hasBudgetOrTime) {
            $missing[] = 'timeline_and_budget';
        }
        if (! $hasContact) {
            $missing[] = 'client_contact';
        }

        $stage = (string) ($this->intake_stage ?: self::STAGE_IDLE);
        $stageLabel = match ($stage) {
            self::STAGE_PROJECT_DISCOVERY => 'Project Discovery',
            self::STAGE_REQUIREMENTS_SCOPE => 'Requirements & Features',
            self::STAGE_PLATFORM_AND_SCALE => 'Platform & Tech Stack',
            self::STAGE_TIMELINE_AND_BUDGET => 'Timeline & Budget',
            self::STAGE_CLIENT_CONTACT => 'Contact & Delivery Details',
            self::STAGE_PROPOSAL_READY => 'Automated Brief Ready',
            default => 'Ready to Assist',
        };

        return [
            'stage' => $stage,
            'stage_label' => $stageLabel,
            'completed_steps' => $completedSteps,
            'total_steps' => 5,
            'percent' => (int) round(($completedSteps / 5) * 100),
            'lead_score' => (int) $this->lead_score,
            'missing_fields' => $missing,
            'proposal_ready' => $stage === self::STAGE_PROPOSAL_READY || ($hasCategory && $hasScope && $hasContact),
            'brief_submitted' => (bool) ($data['brief_submitted'] ?? ($this->contact_inquiry_id !== null)),
        ];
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

    /**
     * @return HasMany<AiAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(AiAttachment::class, 'conversation_id')->orderBy('id');
    }
}
