<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Verified customer satisfaction (CSAT) & project/package review record.
 *
 * Privileged governance columns (`status`, `is_verified`, `is_featured`, `helpful_count`,
 * `admin_reply`, `moderated_by`, `ip_hash`, `published_at`) are deliberately excluded
 * from `$fillable` to eliminate mass-assignment tampering.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $user_id
 * @property int|null $product_id
 * @property int|null $order_id
 * @property int|null $ai_conversation_id
 * @property int|null $review_invite_id
 * @property string $reviewer_name
 * @property string|null $reviewer_email
 * @property string|null $reviewer_role
 * @property string|null $reviewer_company
 * @property string|null $reviewer_location
 * @property string $service_category
 * @property string|null $project_title
 * @property string|null $outcome_highlight
 * @property int $rating
 * @property int|null $quality_rating
 * @property int|null $communication_rating
 * @property int|null $timeliness_rating
 * @property bool $would_recommend
 * @property string $headline
 * @property string $body
 * @property string $source
 * @property string $status
 * @property bool $is_verified
 * @property bool $is_featured
 * @property int $helpful_count
 * @property string|null $admin_reply
 * @property CarbonInterface|null $admin_replied_at
 * @property int|null $admin_replied_by
 * @property int|null $moderated_by
 * @property CarbonInterface|null $moderated_at
 * @property string|null $moderation_note
 * @property string|null $ip_hash
 * @property CarbonInterface|null $published_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User|null $user
 * @property-read Product|null $product
 * @property-read Order|null $order
 * @property-read AiConversation|null $conversation
 * @property-read ReviewInvite|null $invite
 * @property-read User|null $replier
 * @property-read User|null $moderator
 */
class CustomerReview extends Model
{
    public const string STATUS_PENDING = 'pending';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_REJECTED = 'rejected';

    public const string STATUS_HIDDEN = 'hidden';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_HIDDEN,
    ];

    public const string SOURCE_WEB = 'web';

    public const string SOURCE_ORDER = 'order';

    public const string SOURCE_AI_CHAT = 'ai_chat';

    public const string SOURCE_INVITE = 'invite';

    public const string SOURCE_ADMIN = 'admin';

    /** @var list<string> */
    public const array SERVICE_CATEGORIES = [
        'architecture',
        'custom_build',
        'marketplace_package',
        'security_audit',
        'consultation',
        'support',
    ];

    /** @var array<string, string> */
    public const array CATEGORY_LABELS = [
        'architecture' => 'System Architecture',
        'custom_build' => 'Custom Build & SaaS',
        'marketplace_package' => 'Marketplace Package',
        'security_audit' => 'Security & Performance',
        'consultation' => 'Technical Advisory',
        'support' => 'AI & Live Support',
    ];

    /** @var list<string> */
    protected $fillable = [
        'reviewer_name',
        'reviewer_email',
        'reviewer_role',
        'reviewer_company',
        'reviewer_location',
        'service_category',
        'project_title',
        'outcome_highlight',
        'rating',
        'quality_rating',
        'communication_rating',
        'timeliness_rating',
        'would_recommend',
        'headline',
        'body',
    ];

    /** @var list<string> */
    protected $hidden = [
        'reviewer_email',
        'ip_hash',
        'moderation_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'quality_rating' => 'integer',
            'communication_rating' => 'integer',
            'timeliness_rating' => 'integer',
            'would_recommend' => 'boolean',
            'is_verified' => 'boolean',
            'is_featured' => 'boolean',
            'helpful_count' => 'integer',
            'admin_replied_at' => 'datetime',
            'moderated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $review): void {
            if ($review->public_id === '' || ! isset($review->attributes['public_id'])) {
                $review->public_id = (string) Str::ulid();
            }
        });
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
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<AiConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    /** @return BelongsTo<ReviewInvite, $this> */
    public function invite(): BelongsTo
    {
        return $this->belongsTo(ReviewInvite::class, 'review_invite_id');
    }

    /** @return BelongsTo<User, $this> */
    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_replied_by');
    }

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /** @return HasMany<CustomerReviewVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(CustomerReviewVote::class);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->reviewer_name)) ?: [];
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            if ($part !== '') {
                $letters .= mb_strtoupper(mb_substr($part, 0, 1));
            }
        }

        return $letters !== '' ? $letters : 'CL';
    }

    public function categoryLabel(): string
    {
        return self::CATEGORY_LABELS[$this->service_category] ?? 'Client Engagement';
    }

    public function verificationLabel(): ?string
    {
        if (! $this->is_verified) {
            return null;
        }

        if ($this->order_id !== null || $this->source === self::SOURCE_ORDER) {
            return 'Verified Purchase';
        }

        if ($this->review_invite_id !== null || $this->source === self::SOURCE_INVITE) {
            return 'Verified Client';
        }

        return 'Verified Engagement';
    }
}
