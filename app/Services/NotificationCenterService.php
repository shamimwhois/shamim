<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccountRole;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ContactInquiry;
use App\Models\CustomerReview;
use App\Models\Order;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Central real-time notification fan-out service powering:
 * - Native Android heads-up push notifications & foreground popup banners
 * - Web Workspace live floating popup alerts & Notification Bell drawer
 * - Admin live support chat alerts (visitor message, signed-in member join, handoff, inquiries, orders, reviews)
 * - Client real-time alerts (Admin replies & verified order/license unlocks)
 */
class NotificationCenterService
{
    /**
     * Create a notification for every active (non-suspended) administrator.
     *
     * @param  array<string, mixed>  $actionPayload
     */
    public function notifyAdmins(
        string $type,
        string $title,
        string $body,
        string $severity = UserNotification::SEVERITY_INFO,
        ?string $actionRoute = null,
        array $actionPayload = [],
    ): int {
        if (! $this->isReady()) {
            return 0;
        }

        try {
            $adminIds = User::query()
                ->where('role', AccountRole::Admin->value)
                ->whereNull('suspended_at')
                ->pluck('id')
                ->all();

            if ($adminIds === []) {
                return 0;
            }

            $now = now();
            $rows = [];
            $cleanTitle = mb_strimwidth(trim($title), 0, 155, '…');
            $cleanBody = mb_strimwidth(trim($body), 0, 500, '…');
            $encodedPayload = $actionPayload !== [] ? json_encode($actionPayload, JSON_UNESCAPED_UNICODE) : null;

            foreach ($adminIds as $adminId) {
                $rows[] = [
                    'user_id' => (int) $adminId,
                    'type' => $type,
                    'severity' => $severity,
                    'title' => $cleanTitle,
                    'body' => $cleanBody,
                    'action_route' => $actionRoute,
                    'action_payload' => $encodedPayload,
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            UserNotification::query()->insert($rows);

            return count($rows);
        } catch (Throwable $e) {
            Log::warning('Notification fan-out to admins skipped.', ['type' => $type, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * Create a targeted notification for a specific signed-in user.
     *
     * @param  array<string, mixed>  $actionPayload
     */
    public function notifyUser(
        int $userId,
        string $type,
        string $title,
        string $body,
        string $severity = UserNotification::SEVERITY_INFO,
        ?string $actionRoute = null,
        array $actionPayload = [],
    ): ?UserNotification {
        if ($userId <= 0 || ! $this->isReady()) {
            return null;
        }

        try {
            return UserNotification::query()->create([
                'user_id' => $userId,
                'type' => $type,
                'severity' => $severity,
                'title' => mb_strimwidth(trim($title), 0, 155, '…'),
                'body' => mb_strimwidth(trim($body), 0, 500, '…'),
                'action_route' => $actionRoute,
                'action_payload' => $actionPayload !== [] ? $actionPayload : null,
            ]);
        } catch (Throwable $e) {
            Log::warning('User notification creation skipped.', ['user_id' => $userId, 'type' => $type, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public function onVisitorChatMessage(AiConversation $conversation, AiMessage $visitorMessage): void
    {
        $sender = $conversation->visitor_name ?: ($conversation->user_id !== null ? "Member #{$conversation->user_id}" : 'Website Visitor');
        $isHandoff = $conversation->status === AiConversation::STATUS_HUMAN_HANDOFF;

        $this->notifyAdmins(
            type: UserNotification::TYPE_CHAT_MESSAGE,
            title: ($isHandoff ? '💬 Live Support: ' : '💬 New Chat: ').$sender,
            body: mb_strimwidth($visitorMessage->body, 0, 220, '…'),
            severity: $isHandoff ? UserNotification::SEVERITY_URGENT : UserNotification::SEVERITY_INFO,
            actionRoute: '/admin/automation',
            actionPayload: [
                'conversation_public_id' => $conversation->public_id,
                'short_ref' => $conversation->shortRef(),
                'visitor_name' => $sender,
                'status' => $conversation->status,
                'workspace_section' => 'inbox',
            ],
        );
    }

    public function onMemberChatJoined(AiConversation $conversation): void
    {
        $memberName = $conversation->visitor_name ?: 'Signed-In Member';
        $memberEmail = $conversation->visitor_email ?: '';

        $this->notifyAdmins(
            type: UserNotification::TYPE_MEMBER_CHAT_JOINED,
            title: "🟢 {$memberName} opened live chat",
            body: trim($memberEmail !== '' ? "{$memberEmail} joined chat and skipped pre-chat onboarding." : 'Signed-in member is active in chat now.'),
            severity: UserNotification::SEVERITY_SUCCESS,
            actionRoute: '/admin/automation',
            actionPayload: [
                'conversation_public_id' => $conversation->public_id,
                'short_ref' => $conversation->shortRef(),
                'visitor_name' => $memberName,
                'workspace_section' => 'inbox',
            ],
        );
    }

    public function onHumanHandoffRequested(AiConversation $conversation): void
    {
        $visitor = $conversation->visitor_name ?: 'Visitor';
        $reason = $conversation->handoff_reason ?: 'Requested live human engineering support.';

        $this->notifyAdmins(
            type: UserNotification::TYPE_HUMAN_HANDOFF,
            title: "🚨 Live Handoff: {$visitor} [{$conversation->shortRef()}]",
            body: mb_strimwidth($reason, 0, 220, '…'),
            severity: UserNotification::SEVERITY_URGENT,
            actionRoute: '/admin/automation',
            actionPayload: [
                'conversation_public_id' => $conversation->public_id,
                'short_ref' => $conversation->shortRef(),
                'visitor_name' => $visitor,
                'workspace_section' => 'inbox',
            ],
        );
    }

    public function onAdminRepliedToConversation(AiConversation $conversation, AiMessage $adminMessage): void
    {
        if ($conversation->user_id === null) {
            return;
        }

        $sender = $adminMessage->sender_name ?: 'Shamim';

        $this->notifyUser(
            userId: $conversation->user_id,
            type: UserNotification::TYPE_ADMIN_REPLY,
            title: "💬 Reply from {$sender}",
            body: mb_strimwidth($adminMessage->body, 0, 220, '…'),
            severity: UserNotification::SEVERITY_SUCCESS,
            actionRoute: '/',
            actionPayload: [
                'conversation_public_id' => $conversation->public_id,
                'short_ref' => $conversation->shortRef(),
                'target_tab' => 'ai_brain',
            ],
        );
    }

    public function onNewInquiry(ContactInquiry $inquiry): void
    {
        $roleLabel = $inquiry->hiringRoleLabel();
        $prefix = $roleLabel !== null ? "💼 Hire ({$roleLabel})" : "📩 {$inquiry->type->label()} Inquiry";

        $this->notifyAdmins(
            type: UserNotification::TYPE_NEW_INQUIRY,
            title: "{$prefix}: {$inquiry->name}",
            body: mb_strimwidth($inquiry->subject.' — '.$inquiry->message, 0, 220, '…'),
            severity: UserNotification::SEVERITY_WARNING,
            actionRoute: '/admin/inquiries',
            actionPayload: [
                'inquiry_id' => $inquiry->id,
                'hiring_role' => $inquiry->hiring_role,
                'workspace_section' => 'inquiries',
            ],
        );
    }

    public function onNewReview(CustomerReview $review): void
    {
        $stars = str_repeat('★', max(1, min(5, (int) $review->rating)));

        $this->notifyAdmins(
            type: UserNotification::TYPE_NEW_REVIEW,
            title: "⭐ {$review->rating}/5 Review from {$review->reviewer_name}",
            body: "{$stars} \"{$review->headline}\"",
            severity: UserNotification::SEVERITY_INFO,
            actionRoute: '/admin/reviews',
            actionPayload: [
                'review_id' => $review->id,
                'rating' => $review->rating,
                'workspace_section' => 'reviews',
            ],
        );
    }

    public function onOrderFulfilled(Order $order): void
    {
        $buyerName = $order->billing_name ?: 'Customer';

        $this->notifyAdmins(
            type: UserNotification::TYPE_NEW_ORDER,
            title: "💰 Paid Order {$order->order_number}",
            body: "{$buyerName} completed payment ({$order->formattedTotal()}).",
            severity: UserNotification::SEVERITY_SUCCESS,
            actionRoute: '/admin/orders',
            actionPayload: [
                'order_number' => $order->order_number,
                'workspace_section' => 'all_orders',
            ],
        );

        if ($order->user_id > 0) {
            $this->notifyUser(
                userId: $order->user_id,
                type: UserNotification::TYPE_PAYMENT_VERIFIED,
                title: "✅ Order {$order->order_number} Confirmed",
                body: 'Your payment is verified and your digital license & download are ready.',
                severity: UserNotification::SEVERITY_SUCCESS,
                actionRoute: '/dashboard/orders',
                actionPayload: [
                    'order_number' => $order->order_number,
                    'workspace_section' => 'orders',
                ],
            );
        }
    }

    private function isReady(): bool
    {
        static $hasTable = null;
        if ($hasTable === null || app()->runningUnitTests()) {
            $hasTable = Schema::hasTable('user_notifications');
        }

        return $hasTable;
    }
}
