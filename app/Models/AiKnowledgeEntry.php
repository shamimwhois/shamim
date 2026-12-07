<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Self-learned & Admin-tuned AI Brain memory entry with anti-poisoning approval status.
 *
 * @property int $id
 * @property string $category
 * @property string $title
 * @property list<string>|null $trigger_keywords
 * @property string $content
 * @property string $source_type
 * @property int|null $source_conversation_id
 * @property int $confidence_score
 * @property int $usage_count
 * @property int $helpful_votes
 * @property int $unhelpful_votes
 * @property string $status
 * @property int $risk_score
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AiConversation|null $sourceConversation
 * @property-read User|null $approver
 */
#[Fillable([
    'category',
    'title',
    'trigger_keywords',
    'content',
    'source_type',
    'source_conversation_id',
    'confidence_score',
    'usage_count',
    'helpful_votes',
    'unhelpful_votes',
    'status',
    'risk_score',
    'approved_by',
    'approved_at',
])]
class AiKnowledgeEntry extends Model
{
    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_PENDING = 'pending_review';

    public const string STATUS_QUARANTINED = 'quarantined';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_APPROVED,
        self::STATUS_PENDING,
        self::STATUS_QUARANTINED,
    ];

    /** @var list<string> */
    public const array CATEGORIES = [
        'faq',
        'pricing_rule',
        'architecture_pattern',
        'objection_handling',
        'client_case',
        'custom_instruction',
    ];

    public const string SOURCE_MANUAL = 'manual';

    public const string SOURCE_ADMIN_REPLY = 'self_learned_admin';

    public const string SOURCE_CONVERSATION = 'self_learned_conversation';

    public const string SOURCE_DOCUMENT = 'self_learned_document';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger_keywords' => 'array',
            'confidence_score' => 'integer',
            'usage_count' => 'integer',
            'helpful_votes' => 'integer',
            'unhelpful_votes' => 'integer',
            'risk_score' => 'integer',
            'approved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<AiConversation, $this>
     */
    public function sourceConversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'source_conversation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    /**
     * @return array<string, mixed>
     */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'title' => $this->title,
            'trigger_keywords' => is_array($this->trigger_keywords) ? $this->trigger_keywords : [],
            'content' => $this->content,
            'source_type' => $this->source_type,
            'source_conversation_id' => $this->source_conversation_id,
            'confidence_score' => $this->confidence_score,
            'usage_count' => $this->usage_count,
            'helpful_votes' => $this->helpful_votes,
            'unhelpful_votes' => $this->unhelpful_votes,
            'status' => $this->status,
            'risk_score' => $this->risk_score,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
