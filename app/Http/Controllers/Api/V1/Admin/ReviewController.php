<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerReview;
use App\Models\ReviewInvite;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CustomerReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin Customer Satisfaction & Verified Review Governance Console.
 *
 * Manages moderation queues, official Founder public replies, verified badges,
 * homepage featuring, manual testimonial recording, and signed client invite links.
 */
class ReviewController extends Controller
{
    public function index(Request $request, CustomerReviewService $reviews): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in([...CustomerReview::STATUSES, 'all'])],
            'category' => ['nullable', 'string', Rule::in([...CustomerReview::SERVICE_CATEGORIES, 'all'])],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'q' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);

        $query = CustomerReview::query()
            ->with(['product:id,name,slug', 'order:id,order_number']);

        if (isset($validated['status']) && $validated['status'] !== 'all') {
            $query->where('status', $validated['status']);
        }

        if (isset($validated['category']) && $validated['category'] !== 'all') {
            $query->where('service_category', $validated['category']);
        }

        if (isset($validated['rating'])) {
            $query->where('rating', (int) $validated['rating']);
        }

        if (isset($validated['q']) && trim((string) $validated['q']) !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $validated['q'])).'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('reviewer_name', 'like', $term)
                    ->orWhere('reviewer_email', 'like', $term)
                    ->orWhere('reviewer_company', 'like', $term)
                    ->orWhere('project_title', 'like', $term)
                    ->orWhere('headline', 'like', $term)
                    ->orWhere('body', 'like', $term);
            });
        }

        $paginated = $query
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END ASC")
            ->latest('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        $counts = CustomerReview::query()
            ->toBase()
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->map(static fn (mixed $v): int => (int) $v)
            ->all();

        $featuredCount = CustomerReview::query()->approved()->featured()->count();
        $activeInvites = ReviewInvite::query()
            ->whereNull('used_at')
            ->where(static function ($q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->count();

        return response()->json([
            'summary' => $reviews->summary(),
            'counts' => [
                'all' => array_sum($counts),
                'pending' => $counts[CustomerReview::STATUS_PENDING] ?? 0,
                'approved' => $counts[CustomerReview::STATUS_APPROVED] ?? 0,
                'rejected' => $counts[CustomerReview::STATUS_REJECTED] ?? 0,
                'hidden' => $counts[CustomerReview::STATUS_HIDDEN] ?? 0,
                'featured' => $featuredCount,
                'active_invites' => $activeInvites,
            ],
            'categories' => CustomerReview::CATEGORY_LABELS,
            'data' => collect($paginated->items())
                ->map(static fn (CustomerReview $r): array => $reviews->presentAdmin($r))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function store(Request $request, CustomerReviewService $reviews, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'reviewer_name' => ['required', 'string', 'min:2', 'max:120'],
            'reviewer_email' => ['nullable', 'email:rfc', 'max:255'],
            'reviewer_role' => ['nullable', 'string', 'max:120'],
            'reviewer_company' => ['nullable', 'string', 'max:140'],
            'reviewer_location' => ['nullable', 'string', 'max:100'],
            'service_category' => ['required', 'string', Rule::in(CustomerReview::SERVICE_CATEGORIES)],
            'project_title' => ['nullable', 'string', 'max:160'],
            'outcome_highlight' => ['nullable', 'string', 'max:140'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'quality_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'communication_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'timeliness_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'would_recommend' => ['nullable', 'boolean'],
            'headline' => ['required', 'string', 'min:4', 'max:160'],
            'body' => ['required', 'string', 'min:15', 'max:2500'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'is_verified' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
            'admin_reply' => ['nullable', 'string', 'max:1500'],
        ]);

        $review = new CustomerReview([
            'reviewer_name' => trim(strip_tags((string) $validated['reviewer_name'])),
            'reviewer_email' => isset($validated['reviewer_email']) && $validated['reviewer_email'] !== '' ? trim((string) $validated['reviewer_email']) : null,
            'reviewer_role' => isset($validated['reviewer_role']) && $validated['reviewer_role'] !== '' ? trim(strip_tags((string) $validated['reviewer_role'])) : null,
            'reviewer_company' => isset($validated['reviewer_company']) && $validated['reviewer_company'] !== '' ? trim(strip_tags((string) $validated['reviewer_company'])) : null,
            'reviewer_location' => isset($validated['reviewer_location']) && $validated['reviewer_location'] !== '' ? trim(strip_tags((string) $validated['reviewer_location'])) : null,
            'service_category' => (string) $validated['service_category'],
            'project_title' => isset($validated['project_title']) && $validated['project_title'] !== '' ? trim(strip_tags((string) $validated['project_title'])) : null,
            'outcome_highlight' => isset($validated['outcome_highlight']) && $validated['outcome_highlight'] !== '' ? trim(strip_tags((string) $validated['outcome_highlight'])) : null,
            'rating' => (int) $validated['rating'],
            'quality_rating' => isset($validated['quality_rating']) ? (int) $validated['quality_rating'] : null,
            'communication_rating' => isset($validated['communication_rating']) ? (int) $validated['communication_rating'] : null,
            'timeliness_rating' => isset($validated['timeliness_rating']) ? (int) $validated['timeliness_rating'] : null,
            'would_recommend' => array_key_exists('would_recommend', $validated) ? (bool) $validated['would_recommend'] : true,
            'headline' => trim(strip_tags((string) $validated['headline'])),
            'body' => trim(strip_tags((string) $validated['body'])),
        ]);

        $review->public_id = (string) Str::ulid();
        $review->product_id = isset($validated['product_id']) ? (int) $validated['product_id'] : null;
        $review->source = CustomerReview::SOURCE_ADMIN;
        $review->status = CustomerReview::STATUS_APPROVED;
        $review->is_verified = array_key_exists('is_verified', $validated) ? (bool) $validated['is_verified'] : true;
        $review->is_featured = array_key_exists('is_featured', $validated) ? (bool) $validated['is_featured'] : true;
        $review->published_at = now();
        $review->moderated_by = $actor->id;
        $review->moderated_at = now();

        if (! empty($validated['admin_reply'])) {
            $review->admin_reply = trim(strip_tags((string) $validated['admin_reply']));
            $review->admin_replied_at = now();
            $review->admin_replied_by = $actor->id;
        }

        $review->save();
        $reviews->flushCache();

        $audit->record(
            actor: $actor,
            action: 'customer_review.created_by_admin',
            auditableType: CustomerReview::class,
            auditableId: $review->id,
            newValues: ['rating' => $review->rating, 'company' => $review->reviewer_company],
            request: $request,
        );

        return response()->json([
            'message' => 'Verified client testimonial published.',
            'review' => $reviews->presentAdmin($review->load(['product:id,name,slug', 'order:id,order_number'])),
        ], 201);
    }

    public function update(Request $request, CustomerReview $review, CustomerReviewService $reviews, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(CustomerReview::STATUSES)],
            'is_verified' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'outcome_highlight' => ['nullable', 'string', 'max:140'],
            'admin_reply' => ['nullable', 'string', 'max:1500'],
            'moderation_note' => ['nullable', 'string', 'max:500'],
        ]);

        if (array_key_exists('status', $validated)) {
            $nextStatus = (string) $validated['status'];
            $review->status = $nextStatus;
            $review->moderated_by = $actor->id;
            $review->moderated_at = now();
            if ($nextStatus === CustomerReview::STATUS_APPROVED && $review->published_at === null) {
                $review->published_at = now();
            }
        }

        if (array_key_exists('is_verified', $validated)) {
            $review->is_verified = (bool) $validated['is_verified'];
        }

        if (array_key_exists('is_featured', $validated)) {
            $review->is_featured = (bool) $validated['is_featured'];
        }

        if (array_key_exists('outcome_highlight', $validated)) {
            $val = trim(strip_tags((string) ($validated['outcome_highlight'] ?? '')));
            $review->outcome_highlight = $val !== '' ? $val : null;
        }

        if (array_key_exists('moderation_note', $validated)) {
            $val = trim(strip_tags((string) ($validated['moderation_note'] ?? '')));
            $review->moderation_note = $val !== '' ? $val : null;
        }

        if (array_key_exists('admin_reply', $validated)) {
            $reply = trim(strip_tags((string) ($validated['admin_reply'] ?? '')));
            if ($reply === '') {
                $review->admin_reply = null;
                $review->admin_replied_at = null;
                $review->admin_replied_by = null;
            } else {
                $review->admin_reply = $reply;
                $review->admin_replied_at = now();
                $review->admin_replied_by = $actor->id;
            }
        }

        $review->save();
        $reviews->flushCache();

        $audit->record(
            actor: $actor,
            action: 'customer_review.moderated',
            auditableType: CustomerReview::class,
            auditableId: $review->id,
            newValues: [
                'status' => $review->status,
                'is_verified' => $review->is_verified,
                'is_featured' => $review->is_featured,
                'has_reply' => $review->admin_reply !== null,
            ],
            request: $request,
        );

        return response()->json([
            'message' => 'Customer review updated.',
            'review' => $reviews->presentAdmin($review->load(['product:id,name,slug', 'order:id,order_number'])),
        ]);
    }

    public function bulk(Request $request, CustomerReviewService $reviews, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array{ids: list<int>, action: string} $validated */
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer', 'distinct'],
            'action' => ['required', 'string', Rule::in(['approve', 'reject', 'hide', 'feature', 'unfeature', 'delete'])],
        ]);

        $items = CustomerReview::query()->whereIn('id', $validated['ids'])->get();
        $affected = 0;

        foreach ($items as $review) {
            match ($validated['action']) {
                'approve' => (function () use ($review, $actor): void {
                    $review->status = CustomerReview::STATUS_APPROVED;
                    $review->published_at ??= now();
                    $review->moderated_by = $actor->id;
                    $review->moderated_at = now();
                    $review->save();
                })(),
                'reject' => (function () use ($review, $actor): void {
                    $review->status = CustomerReview::STATUS_REJECTED;
                    $review->is_featured = false;
                    $review->moderated_by = $actor->id;
                    $review->moderated_at = now();
                    $review->save();
                })(),
                'hide' => (function () use ($review, $actor): void {
                    $review->status = CustomerReview::STATUS_HIDDEN;
                    $review->is_featured = false;
                    $review->moderated_by = $actor->id;
                    $review->moderated_at = now();
                    $review->save();
                })(),
                'feature' => (function () use ($review): void {
                    $review->is_featured = true;
                    $review->save();
                })(),
                'unfeature' => (function () use ($review): void {
                    $review->is_featured = false;
                    $review->save();
                })(),
                'delete' => $review->delete(),
                default => null,
            };
            $affected++;
        }

        $reviews->flushCache();

        $audit->record(
            actor: $actor,
            action: 'customer_review.bulk_'.$validated['action'],
            auditableType: CustomerReview::class,
            newValues: ['count' => $affected, 'ids' => $validated['ids']],
            request: $request,
        );

        return response()->json([
            'message' => "Updated {$affected} review(s).",
            'affected' => $affected,
        ]);
    }

    public function destroy(Request $request, CustomerReview $review, CustomerReviewService $reviews, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $meta = ['public_id' => $review->public_id, 'reviewer' => $review->reviewer_name, 'rating' => $review->rating];
        $reviewId = $review->id;
        $review->delete();
        $reviews->flushCache();

        $audit->record(
            actor: $actor,
            action: 'customer_review.deleted',
            auditableType: CustomerReview::class,
            auditableId: $reviewId,
            oldValues: $meta,
            request: $request,
        );

        return response()->json(['message' => 'Customer review deleted.']);
    }

    public function invites(CustomerReviewService $reviews): JsonResponse
    {
        $invites = ReviewInvite::query()
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(static fn (ReviewInvite $invite): array => $reviews->presentInviteAdmin($invite))
            ->values()
            ->all();

        return response()->json(['data' => $invites]);
    }

    public function storeInvite(Request $request, CustomerReviewService $reviews, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'client_name' => ['required', 'string', 'min:2', 'max:120'],
            'client_email' => ['required', 'email:rfc', 'max:255'],
            'client_company' => ['nullable', 'string', 'max:140'],
            'client_role' => ['nullable', 'string', 'max:120'],
            'service_category' => ['required', 'string', Rule::in(CustomerReview::SERVICE_CATEGORIES)],
            'project_title' => ['nullable', 'string', 'max:160'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'auto_approve' => ['nullable', 'boolean'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        $days = (int) ($validated['expires_in_days'] ?? 30);

        $invite = new ReviewInvite([
            'client_name' => trim(strip_tags((string) $validated['client_name'])),
            'client_email' => trim((string) $validated['client_email']),
            'client_company' => isset($validated['client_company']) && $validated['client_company'] !== ''
                ? trim(strip_tags((string) $validated['client_company']))
                : null,
            'client_role' => isset($validated['client_role']) && $validated['client_role'] !== ''
                ? trim(strip_tags((string) $validated['client_role']))
                : null,
            'service_category' => (string) $validated['service_category'],
            'project_title' => isset($validated['project_title']) && $validated['project_title'] !== ''
                ? trim(strip_tags((string) $validated['project_title']))
                : null,
            'product_id' => isset($validated['product_id']) ? (int) $validated['product_id'] : null,
            'auto_approve' => (bool) ($validated['auto_approve'] ?? true),
            'expires_at' => now()->addDays($days),
        ]);

        $invite->token = bin2hex(random_bytes(24));
        $invite->created_by = $actor->id;
        $invite->save();

        $audit->record(
            actor: $actor,
            action: 'review_invite.created',
            auditableType: ReviewInvite::class,
            auditableId: $invite->id,
            newValues: ['client_email' => $invite->client_email, 'project_title' => $invite->project_title],
            request: $request,
        );

        return response()->json([
            'message' => 'Verified client review invitation link generated.',
            'invite' => $reviews->presentInviteAdmin($invite),
        ], 201);
    }

    public function destroyInvite(Request $request, ReviewInvite $invite, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $meta = ['client_email' => $invite->client_email, 'status' => $invite->statusLabel()];
        $inviteId = $invite->id;
        $invite->delete();

        $audit->record(
            actor: $actor,
            action: 'review_invite.revoked',
            auditableType: ReviewInvite::class,
            auditableId: $inviteId,
            oldValues: $meta,
            request: $request,
        );

        return response()->json(['message' => 'Review invitation link removed.']);
    }
}
