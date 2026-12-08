<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\CustomerReview;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReviewInvite;
use App\Models\User;
use App\Services\CustomerReviewService;
use App\Services\NotificationCenterService;
use App\Services\Telegram\TelegramBotService;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Public Customer Satisfaction (CSAT) & Verified Review endpoints.
 *
 * Supports four verified submission paths:
 *  1. Direct public review form (enters Admin moderation queue cleanly).
 *  2. Verified Buyer review linked to a paid Order / Marketplace Product.
 *  3. Signed one-time Client Review Invite token (`/reviews?invite=...`).
 *  4. Post-chat CSAT rating from an active AI Brain / Telegram Support session.
 */
class CustomerReviewController extends Controller
{
    public function index(Request $request, CustomerReviewService $reviews): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['nullable', 'string', Rule::in(CustomerReview::SERVICE_CATEGORIES)],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'verified' => ['nullable', 'boolean'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', Rule::in(['featured', 'highest', 'newest', 'helpful'])],
            'q' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:3', 'max:24'],
        ]);

        $productId = isset($validated['product_id']) ? (int) $validated['product_id'] : null;
        $sort = (string) ($validated['sort'] ?? 'featured');
        $perPage = (int) ($validated['per_page'] ?? 9);

        $query = CustomerReview::query()
            ->approved()
            ->with('product:id,name,slug');

        if (isset($validated['category']) && $validated['category'] !== '') {
            $query->where('service_category', $validated['category']);
        }

        if (isset($validated['rating'])) {
            $query->where('rating', (int) $validated['rating']);
        }

        if (! empty($validated['verified'])) {
            $query->where('is_verified', true);
        }

        if ($productId !== null) {
            $query->where('product_id', $productId);
        }

        if (isset($validated['q']) && trim((string) $validated['q']) !== '') {
            SqlLike::whereContains(
                $query,
                ['reviewer_name', 'reviewer_company', 'project_title', 'headline', 'body'],
                trim((string) $validated['q']),
            );
        }

        match ($sort) {
            'highest' => $query->orderByDesc('rating')->orderByDesc('is_verified')->orderByDesc('published_at'),
            'newest' => $query->orderByDesc('published_at')->orderByDesc('id'),
            'helpful' => $query->orderByDesc('helpful_count')->orderByDesc('rating')->orderByDesc('published_at'),
            default => $query->orderByDesc('is_featured')->orderByDesc('is_verified')->orderByDesc('rating')->orderByDesc('published_at'),
        };

        $paginated = $query->paginate($perPage);

        /** @var User|null $viewer */
        $viewer = Auth::guard('sanctum')->user();
        $voterHash = $reviews->voterHash($viewer?->id, (string) $request->ip());
        /** @var list<int> $reviewIds */
        $reviewIds = array_values(collect($paginated->items())->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $votedIds = $reviews->votedReviewIds($reviewIds, $voterHash);

        return response()->json([
            'summary' => $reviews->summary($productId),
            'categories' => CustomerReview::CATEGORY_LABELS,
            'data' => collect($paginated->items())
                ->map(static fn (CustomerReview $r): array => $reviews->presentPublic($r, isset($votedIds[$r->id])))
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

    public function showInvite(string $token): JsonResponse
    {
        if (strlen($token) < 16 || strlen($token) > 64 || ! ctype_xdigit($token)) {
            return response()->json([
                'valid' => false,
                'message' => 'This review invitation link is invalid.',
            ], 404);
        }

        $invite = ReviewInvite::query()
            ->with('product:id,name,slug')
            ->where('token', $token)
            ->first();

        if ($invite === null) {
            return response()->json([
                'valid' => false,
                'message' => 'This review invitation link could not be found.',
            ], 404);
        }

        if ($invite->used_at !== null) {
            return response()->json([
                'valid' => false,
                'reason' => 'used',
                'message' => 'Thank you — this invitation has already been used to submit a verified review.',
            ], 410);
        }

        if ($invite->expires_at !== null && $invite->expires_at->isPast()) {
            return response()->json([
                'valid' => false,
                'reason' => 'expired',
                'message' => 'This review invitation link has expired. You can still submit a review directly below.',
            ], 410);
        }

        return response()->json([
            'valid' => true,
            'invite' => [
                'client_name' => $invite->client_name,
                'client_company' => $invite->client_company,
                'client_role' => $invite->client_role,
                'service_category' => $invite->service_category,
                'project_title' => $invite->project_title,
                'product' => $invite->product !== null ? [
                    'id' => $invite->product->id,
                    'name' => $invite->product->name,
                    'slug' => $invite->product->slug,
                ] : null,
                'auto_approve' => $invite->auto_approve,
            ],
        ]);
    }

    public function store(
        Request $request,
        CustomerReviewService $reviews,
        TelegramBotService $telegram,
    ): JsonResponse {
        // Silent honeypot spam defense: bots filling hidden `website_url` are rejected cleanly.
        if (filled($request->input('website_url'))) {
            return response()->json([
                'message' => 'Invalid review submission detected.',
            ], 422);
        }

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
            'invite_token' => ['nullable', 'string', 'max:64'],
            'order_number' => ['nullable', 'string', 'max:60'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'conversation_public_id' => ['nullable', 'string', 'max:40'],
        ]);

        /** @var User|null $authUser */
        $authUser = Auth::guard('sanctum')->user();
        $ipHash = hash('sha256', (string) $request->ip().'|review_submit|'.(string) config('app.key'));

        $sanitized = $reviews->sanitizeSubmission((string) $validated['headline'], (string) $validated['body']);
        if (mb_strlen($sanitized['headline']) < 3 || mb_strlen($sanitized['body']) < 12) {
            return response()->json([
                'message' => 'Please provide a clear review headline and at least a short sentence of feedback.',
            ], 422);
        }

        $txResult = DB::transaction(static function () use ($request, $validated, $authUser, $ipHash, $sanitized): array {
            $source = CustomerReview::SOURCE_WEB;
            $isVerified = false;
            $autoApprove = false;
            $resolvedInvite = null;
            $resolvedOrder = null;
            $resolvedProductId = isset($validated['product_id']) ? (int) $validated['product_id'] : null;
            $resolvedConversation = null;

            // Path 1: Cryptographic signed Client Invite Link (row-locked to prevent concurrent replay)
            if (! empty($validated['invite_token'])) {
                $token = trim((string) $validated['invite_token']);
                $invite = ReviewInvite::query()->where('token', $token)->lockForUpdate()->first();
                if ($invite === null || ! $invite->isUsable()) {
                    return [
                        'error' => response()->json([
                            'message' => 'This client review invitation link is invalid, expired, or already used.',
                        ], 422),
                    ];
                }

                $resolvedInvite = $invite;
                $source = CustomerReview::SOURCE_INVITE;
                $isVerified = true;
                $autoApprove = $invite->auto_approve;
                if ($invite->product_id !== null) {
                    $resolvedProductId = $invite->product_id;
                }
                if ($invite->order_id !== null) {
                    $resolvedOrder = Order::query()->find($invite->order_id);
                }
            }

            // Path 2: Authenticated Verified Buyer reviewing a Paid Order (row-locked)
            if ($resolvedInvite === null && ! empty($validated['order_number'])) {
                if ($authUser === null) {
                    return [
                        'error' => response()->json([
                            'message' => 'Please sign in to submit a verified purchase review.',
                        ], 401),
                    ];
                }

                $order = Order::query()
                    ->with('items')
                    ->where('order_number', trim((string) $validated['order_number']))
                    ->where('user_id', $authUser->id)
                    ->where('status', OrderStatus::Paid->value)
                    ->lockForUpdate()
                    ->first();

                if ($order === null) {
                    return [
                        'error' => response()->json([
                            'message' => 'Only completed paid orders belonging to your account can receive a verified purchase review.',
                        ], 403),
                    ];
                }

                $orderProductIds = $order->items->pluck('product_id')->filter()->map(static fn ($id): int => (int) $id)->all();
                if ($resolvedProductId !== null && ! in_array($resolvedProductId, $orderProductIds, true)) {
                    return [
                        'error' => response()->json([
                            'message' => 'The selected package is not part of this order.',
                        ], 422),
                    ];
                }

                if ($resolvedProductId === null && $orderProductIds !== []) {
                    $resolvedProductId = $orderProductIds[0];
                }

                $duplicateOrderReview = CustomerReview::query()
                    ->where('order_id', $order->id)
                    ->when($resolvedProductId !== null, static fn ($q) => $q->where('product_id', $resolvedProductId))
                    ->exists();

                if ($duplicateOrderReview) {
                    return [
                        'error' => response()->json([
                            'message' => 'You have already submitted a verified review for this order.',
                        ], 409),
                    ];
                }

                $resolvedOrder = $order;
                $source = CustomerReview::SOURCE_ORDER;
                $isVerified = true;
            }

            // Path 3: Post-Chat CSAT linked to an authenticated AI Assistant session token (row-locked)
            if ($resolvedInvite === null && $resolvedOrder === null && ! empty($validated['conversation_public_id'])) {
                $sessionToken = trim((string) $request->header('X-Assistant-Token', ''));
                $conversation = AiConversation::query()
                    ->where('public_id', trim((string) $validated['conversation_public_id']))
                    ->lockForUpdate()
                    ->first();

                if ($conversation === null || $sessionToken === '' || ! $conversation->matchesSessionToken($sessionToken)) {
                    return [
                        'error' => response()->json([
                            'message' => 'Invalid chat session token for satisfaction feedback.',
                        ], 403),
                    ];
                }

                $duplicateChatReview = CustomerReview::query()
                    ->where('ai_conversation_id', $conversation->id)
                    ->exists();

                if ($duplicateChatReview) {
                    return [
                        'error' => response()->json([
                            'message' => 'Thank you — you have already rated this conversation.',
                        ], 409),
                    ];
                }

                $resolvedConversation = $conversation;
                $source = CustomerReview::SOURCE_AI_CHAT;
            }

            // Cooldown duplicate spam defense for anonymous public submissions (max 2 per 30 minutes per IP)
            if ($source === CustomerReview::SOURCE_WEB) {
                $recentFromIp = CustomerReview::query()
                    ->where('ip_hash', $ipHash)
                    ->where('created_at', '>=', now()->subMinutes(30))
                    ->count();

                if ($recentFromIp >= 2) {
                    return [
                        'error' => response()->json([
                            'message' => 'You recently submitted feedback. Please wait a bit before submitting another review.',
                        ], 429),
                    ];
                }
            }

            $productModel = $resolvedProductId !== null ? Product::query()->find($resolvedProductId) : null;
            $inviteProjectTitle = $resolvedInvite !== null ? $resolvedInvite->project_title : null;
            $inviteEmail = $resolvedInvite !== null ? $resolvedInvite->client_email : null;
            $projectTitle = isset($validated['project_title']) && trim((string) $validated['project_title']) !== ''
                ? trim(strip_tags((string) $validated['project_title']))
                : ($inviteProjectTitle ?? $productModel?->name);

            $review = new CustomerReview([
                'reviewer_name' => trim(strip_tags((string) $validated['reviewer_name'])),
                'reviewer_email' => $inviteEmail
                    ?? (isset($validated['reviewer_email']) && $validated['reviewer_email'] !== '' ? trim((string) $validated['reviewer_email']) : $authUser?->email),
                'reviewer_role' => isset($validated['reviewer_role']) && $validated['reviewer_role'] !== ''
                    ? trim(strip_tags((string) $validated['reviewer_role']))
                    : $resolvedInvite?->client_role,
                'reviewer_company' => isset($validated['reviewer_company']) && $validated['reviewer_company'] !== ''
                    ? trim(strip_tags((string) $validated['reviewer_company']))
                    : $resolvedInvite?->client_company,
                'reviewer_location' => isset($validated['reviewer_location']) && $validated['reviewer_location'] !== ''
                    ? trim(strip_tags((string) $validated['reviewer_location']))
                    : null,
                'service_category' => (string) $validated['service_category'],
                'project_title' => $projectTitle,
                'outcome_highlight' => isset($validated['outcome_highlight']) && $validated['outcome_highlight'] !== ''
                    ? trim(strip_tags((string) $validated['outcome_highlight']))
                    : null,
                'rating' => (int) $validated['rating'],
                'quality_rating' => isset($validated['quality_rating']) ? (int) $validated['quality_rating'] : null,
                'communication_rating' => isset($validated['communication_rating']) ? (int) $validated['communication_rating'] : null,
                'timeliness_rating' => isset($validated['timeliness_rating']) ? (int) $validated['timeliness_rating'] : null,
                'would_recommend' => array_key_exists('would_recommend', $validated) ? (bool) $validated['would_recommend'] : true,
                'headline' => $sanitized['headline'],
                'body' => $sanitized['body'],
            ]);

            $review->public_id = (string) Str::ulid();
            $review->user_id = $authUser?->id;
            $review->product_id = $productModel?->id;
            $review->order_id = $resolvedOrder?->id;
            $review->ai_conversation_id = $resolvedConversation?->id;
            $review->review_invite_id = $resolvedInvite?->id;
            $review->source = $source;
            $review->is_verified = $isVerified;
            $review->is_featured = false;
            $review->helpful_count = 0;
            $review->ip_hash = $ipHash;

            // High-risk injection/XSS payloads always hold in moderation even if invite auto_approve=true.
            if ($sanitized['flagged']) {
                $review->status = CustomerReview::STATUS_PENDING;
                $review->moderation_note = 'Auto-flagged by safety guard: '.($sanitized['reason'] ?? 'suspicious payload');
            } elseif ($autoApprove) {
                $review->status = CustomerReview::STATUS_APPROVED;
                $review->published_at = now();
            } else {
                $review->status = CustomerReview::STATUS_PENDING;
            }

            $review->save();

            if ($resolvedInvite !== null) {
                $resolvedInvite->used_at = now();
                $resolvedInvite->save();
            }

            return ['review' => $review];
        });

        if (isset($txResult['error'])) {
            return $txResult['error'];
        }

        /** @var CustomerReview $review */
        $review = $txResult['review'];

        if ($review->status === CustomerReview::STATUS_APPROVED) {
            $reviews->flushCache();
        }

        // Non-blocking Telegram + real-time Admin App/Web notification so Admin can moderate & reply rapidly.
        app(NotificationCenterService::class)->onNewReview($review);
        try {
            $telegram->notifyNewReview($review);
        } catch (Throwable) {
            // Never block client feedback if Telegram is offline or unconfigured
        }

        return response()->json([
            'message' => $review->status === CustomerReview::STATUS_APPROVED
                ? 'Thank you! Your verified review is now live on the client wall.'
                : 'Thank you for your feedback! Your review has been received and queued for quick verification.',
            'published' => $review->status === CustomerReview::STATUS_APPROVED,
            'review' => $reviews->presentPublic($review, false),
        ], 201);
    }

    public function toggleHelpful(
        Request $request,
        CustomerReview $review,
        CustomerReviewService $reviews,
    ): JsonResponse {
        if ($review->status !== CustomerReview::STATUS_APPROVED) {
            return response()->json(['message' => 'Review not found.'], 404);
        }

        /** @var User|null $viewer */
        $viewer = Auth::guard('sanctum')->user();
        $voterHash = $reviews->voterHash($viewer?->id, (string) $request->ip());
        $result = $reviews->toggleHelpfulVote($review, $voterHash);

        return response()->json([
            'public_id' => $review->public_id,
            'helpful_count' => $result['helpful_count'],
            'viewer_voted' => $result['viewer_voted'],
        ]);
    }
}
