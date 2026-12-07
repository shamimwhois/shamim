<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CustomerReview;
use App\Models\CustomerReviewVote;
use App\Models\ReviewInvite;
use App\Services\Security\AiPromptSafetyGuard;
use App\Support\ContentCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Centralized Customer Satisfaction (CSAT) & Verified Review Engine.
 *
 * Handles cached summary telemetry, privacy-safe public presentation (never exposing
 * emails or IP hashes), idempotent helpful votes, invite link generation, AI/MCP
 * social-proof context, and Schema.org structured data payloads.
 */
class CustomerReviewService
{
    public function __construct(
        private readonly AiPromptSafetyGuard $safety,
    ) {}

    /**
     * Compute aggregate CSAT metrics & star distribution for approved reviews.
     *
     * @return array{
     *     total_reviews: int,
     *     verified_count: int,
     *     average_rating: float,
     *     recommend_rate: int,
     *     sub_ratings: array{quality: float|null, communication: float|null, timeliness: float|null},
     *     distribution: array<int, int>,
     *     category_counts: array<string, int>
     * }
     */
    public function summary(?int $productId = null): array
    {
        $empty = [
            'total_reviews' => 0,
            'verified_count' => 0,
            'average_rating' => 0.0,
            'recommend_rate' => 0,
            'sub_ratings' => [
                'quality' => null,
                'communication' => null,
                'timeliness' => null,
            ],
            'distribution' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
            'category_counts' => [],
        ];

        try {
            if (! Schema::hasTable('customer_reviews')) {
                return $empty;
            }
        } catch (Throwable) {
            return $empty;
        }

        $cacheKey = $productId !== null
            ? "reviews.summary.product.{$productId}"
            : 'reviews.summary.global';

        /** @var array{total_reviews: int, verified_count: int, average_rating: float, recommend_rate: int, sub_ratings: array{quality: float|null, communication: float|null, timeliness: float|null}, distribution: array<int, int>, category_counts: array<string, int>} */
        return ContentCache::flexible($cacheKey, 120, 600, static function () use ($productId, $empty): array {
            $base = CustomerReview::query()
                ->approved()
                ->when($productId !== null, static fn ($q) => $q->where('product_id', $productId));

            /** @var object{total: int|string|null, verified: int|string|null, avg_rating: float|string|null, rec_count: int|string|null, avg_quality: float|string|null, avg_comm: float|string|null, avg_time: float|string|null}|null $agg */
            $agg = (clone $base)
                ->toBase()
                ->selectRaw(
                    'COUNT(*) as total, SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) as verified, AVG(rating) as avg_rating, SUM(CASE WHEN would_recommend = 1 THEN 1 ELSE 0 END) as rec_count, AVG(quality_rating) as avg_quality, AVG(communication_rating) as avg_comm, AVG(timeliness_rating) as avg_time',
                )
                ->first();

            $total = (int) ($agg->total ?? 0);
            if ($total === 0) {
                return $empty;
            }

            $distRows = (clone $base)
                ->toBase()
                ->selectRaw('rating, COUNT(*) as cnt')
                ->groupBy('rating')
                ->pluck('cnt', 'rating');

            $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
            foreach ($distRows as $star => $cnt) {
                $starInt = (int) $star;
                if (isset($distribution[$starInt])) {
                    $distribution[$starInt] = (int) $cnt;
                }
            }

            $catRows = (clone $base)
                ->toBase()
                ->selectRaw('service_category, COUNT(*) as cnt')
                ->groupBy('service_category')
                ->pluck('cnt', 'service_category');

            $categoryCounts = [];
            foreach ($catRows as $cat => $cnt) {
                $categoryCounts[(string) $cat] = (int) $cnt;
            }

            return [
                'total_reviews' => $total,
                'verified_count' => (int) ($agg->verified ?? 0),
                'average_rating' => round((float) ($agg->avg_rating ?? 0.0), 1),
                'recommend_rate' => (int) round(((int) ($agg->rec_count ?? 0) / $total) * 100),
                'sub_ratings' => [
                    'quality' => $agg->avg_quality !== null ? round((float) $agg->avg_quality, 1) : null,
                    'communication' => $agg->avg_comm !== null ? round((float) $agg->avg_comm, 1) : null,
                    'timeliness' => $agg->avg_time !== null ? round((float) $agg->avg_time, 1) : null,
                ],
                'distribution' => $distribution,
                'category_counts' => $categoryCounts,
            ];
        });
    }

    /**
     * Featured approved reviews for the Homepage showcase.
     *
     * @return list<array<string, mixed>>
     */
    public function featuredReviews(int $limit = 6, ?string $voterHash = null): array
    {
        try {
            if (! Schema::hasTable('customer_reviews')) {
                return [];
            }
        } catch (Throwable) {
            return [];
        }

        $reviews = CustomerReview::query()
            ->approved()
            ->with('product:id,name,slug')
            ->orderByDesc('is_featured')
            ->orderByDesc('is_verified')
            ->orderByDesc('rating')
            ->orderByDesc('published_at')
            ->limit(max(1, min(12, $limit)))
            ->get();

        /** @var list<int> $ids */
        $ids = array_values($reviews->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $votedIds = $this->votedReviewIds($ids, $voterHash);

        return array_values(
            $reviews
                ->map(fn (CustomerReview $review): array => $this->presentPublic($review, isset($votedIds[$review->id])))
                ->all(),
        );
    }

    /**
     * Approved reviews scoped to a single Marketplace product.
     *
     * @return list<array<string, mixed>>
     */
    public function productReviews(int $productId, int $limit = 10, ?string $voterHash = null): array
    {
        try {
            if (! Schema::hasTable('customer_reviews')) {
                return [];
            }
        } catch (Throwable) {
            return [];
        }

        $reviews = CustomerReview::query()
            ->approved()
            ->where('product_id', $productId)
            ->orderByDesc('is_verified')
            ->orderByDesc('helpful_count')
            ->orderByDesc('published_at')
            ->limit(max(1, min(30, $limit)))
            ->get();

        /** @var list<int> $ids */
        $ids = array_values($reviews->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $votedIds = $this->votedReviewIds($ids, $voterHash);

        return array_values(
            $reviews
                ->map(fn (CustomerReview $review): array => $this->presentPublic($review, isset($votedIds[$review->id])))
                ->all(),
        );
    }

    /**
     * Public privacy-safe review payload (NEVER exposes email, IP hash, or moderation notes).
     *
     * @return array<string, mixed>
     */
    public function presentPublic(CustomerReview $review, bool $viewerVoted = false): array
    {
        return [
            'public_id' => $review->public_id,
            'reviewer_name' => $review->reviewer_name,
            'reviewer_initials' => $review->initials(),
            'reviewer_role' => $review->reviewer_role,
            'reviewer_company' => $review->reviewer_company,
            'reviewer_location' => $review->reviewer_location,
            'service_category' => $review->service_category,
            'service_category_label' => $review->categoryLabel(),
            'project_title' => $review->project_title,
            'outcome_highlight' => $review->outcome_highlight,
            'rating' => $review->rating,
            'quality_rating' => $review->quality_rating,
            'communication_rating' => $review->communication_rating,
            'timeliness_rating' => $review->timeliness_rating,
            'would_recommend' => $review->would_recommend,
            'headline' => $review->headline,
            'body' => $review->body,
            'source' => $review->source,
            'is_verified' => $review->is_verified,
            'verification_label' => $review->verificationLabel(),
            'is_featured' => $review->is_featured,
            'helpful_count' => $review->helpful_count,
            'viewer_voted' => $viewerVoted,
            'admin_reply' => $review->admin_reply,
            'admin_replied_at' => $review->admin_replied_at?->toIso8601String(),
            'product' => $review->relationLoaded('product') && $review->product !== null
                ? [
                    'id' => $review->product->id,
                    'name' => $review->product->name,
                    'slug' => $review->product->slug,
                ]
                : null,
            'published_at' => ($review->published_at ?? $review->created_at)?->toIso8601String(),
        ];
    }

    /**
     * Complete Admin governance payload including contact email, moderation state, and links.
     *
     * @return array<string, mixed>
     */
    public function presentAdmin(CustomerReview $review): array
    {
        return array_merge($this->presentPublic($review, false), [
            'id' => $review->id,
            'status' => $review->status,
            'reviewer_email' => $review->reviewer_email,
            'user_id' => $review->user_id,
            'order_id' => $review->order_id,
            'order_number' => $review->relationLoaded('order') && $review->order !== null
                ? $review->order->order_number
                : null,
            'ai_conversation_id' => $review->ai_conversation_id,
            'review_invite_id' => $review->review_invite_id,
            'moderation_note' => $review->moderation_note,
            'moderated_at' => $review->moderated_at?->toIso8601String(),
            'created_at' => $review->created_at?->toIso8601String(),
        ]);
    }

    /**
     * Admin invite link representation.
     *
     * @return array<string, mixed>
     */
    public function presentInviteAdmin(ReviewInvite $invite): array
    {
        $url = url('/reviews?invite='.$invite->token);

        return [
            'id' => $invite->id,
            'token' => $invite->token,
            'invite_url' => $url,
            'client_name' => $invite->client_name,
            'client_email' => $invite->client_email,
            'client_company' => $invite->client_company,
            'client_role' => $invite->client_role,
            'service_category' => $invite->service_category,
            'service_category_label' => CustomerReview::CATEGORY_LABELS[$invite->service_category] ?? 'Client Engagement',
            'project_title' => $invite->project_title,
            'product_id' => $invite->product_id,
            'auto_approve' => $invite->auto_approve,
            'status' => $invite->statusLabel(),
            'is_usable' => $invite->isUsable(),
            'expires_at' => $invite->expires_at?->toIso8601String(),
            'used_at' => $invite->used_at?->toIso8601String(),
            'created_at' => $invite->created_at?->toIso8601String(),
        ];
    }

    /**
     * Sanitize user-submitted review text and flag high-risk injection/XSS payloads.
     *
     * @return array{headline: string, body: string, flagged: bool, reason: string|null}
     */
    public function sanitizeSubmission(string $headline, string $body): array
    {
        $cleanHeadline = trim(strip_tags($this->safety->sanitizeUntrustedText($headline, 160)));
        $cleanBody = trim(strip_tags($this->safety->sanitizeUntrustedText($body, 2500)));

        $scan = $this->safety->assessRisk($cleanHeadline."\n".$cleanBody);

        return [
            'headline' => $cleanHeadline,
            'body' => $cleanBody,
            'flagged' => $scan['is_high_risk'],
            'reason' => $scan['is_high_risk'] ? implode(', ', $scan['flags']) : null,
        ];
    }

    /**
     * Idempotent toggle for "Helpful" votes on an approved review.
     *
     * @return array{helpful_count: int, viewer_voted: bool}
     */
    public function toggleHelpfulVote(CustomerReview $review, string $voterHash): array
    {
        return DB::transaction(static function () use ($review, $voterHash): array {
            $existing = CustomerReviewVote::query()
                ->where('customer_review_id', $review->id)
                ->where('voter_hash', $voterHash)
                ->first();

            if ($existing !== null) {
                $existing->delete();
                $nextCount = max(0, $review->helpful_count - 1);
                $review->helpful_count = $nextCount;
                $review->save();

                return ['helpful_count' => $nextCount, 'viewer_voted' => false];
            }

            CustomerReviewVote::query()->create([
                'customer_review_id' => $review->id,
                'voter_hash' => $voterHash,
            ]);

            $review->increment('helpful_count');
            $review->refresh();

            return ['helpful_count' => $review->helpful_count, 'viewer_voted' => true];
        });
    }

    /**
     * Deterministic privacy-preserving voter fingerprint (salted SHA-256).
     */
    public function voterHash(?int $userId, string $ip): string
    {
        $identity = $userId !== null ? "user:{$userId}" : "ip:{$ip}";

        return hash('sha256', $identity.'|review_vote|'.(string) config('app.key'));
    }

    /**
     * Lookup map of review IDs already voted helpful by the current viewer.
     *
     * @param  list<int>  $reviewIds
     * @return array<int, true>
     */
    public function votedReviewIds(array $reviewIds, ?string $voterHash): array
    {
        if ($voterHash === null || $reviewIds === []) {
            return [];
        }

        $ids = CustomerReviewVote::query()
            ->where('voter_hash', $voterHash)
            ->whereIn('customer_review_id', $reviewIds)
            ->pluck('customer_review_id')
            ->all();

        $map = [];
        foreach ($ids as $id) {
            $map[(int) $id] = true;
        }

        return $map;
    }

    /**
     * Concise verified social-proof digest for AI Brain grounding & MCP tools.
     */
    public function aiSocialProofDigest(int $limit = 4): string
    {
        $summary = $this->summary();
        if ($summary['total_reviews'] === 0) {
            return '- Client reviews are collected after project delivery and available on /reviews.';
        }

        $lines = [
            sprintf(
                'Aggregate Client Satisfaction: %.1f/5.0 across %d verified/approved review(s) · %d%% would recommend.',
                $summary['average_rating'],
                $summary['total_reviews'],
                $summary['recommend_rate'],
            ),
        ];

        $featured = $this->featuredReviews($limit);
        foreach ($featured as $item) {
            $company = is_string($item['reviewer_company']) && $item['reviewer_company'] !== ''
                ? " ({$item['reviewer_company']})"
                : '';
            $outcome = is_string($item['outcome_highlight']) && $item['outcome_highlight'] !== ''
                ? " [{$item['outcome_highlight']}]"
                : '';
            $lines[] = sprintf(
                '- %d/5 ★ %s%s — "%s"%s',
                (int) $item['rating'],
                (string) $item['reviewer_name'],
                $company,
                (string) $item['headline'],
                $outcome,
            );
        }

        return implode("\n", $lines);
    }

    /**
     * Flush review caches cleanly after moderation or publication mutations.
     */
    public function flushCache(): void
    {
        ContentCache::flush();
    }
}
