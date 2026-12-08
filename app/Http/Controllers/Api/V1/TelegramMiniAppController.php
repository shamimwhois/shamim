<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Assistant\HandleTelegramWebhook;
use App\Http\Controllers\Controller;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiKnowledgeEntry;
use App\Models\AiMessage;
use App\Models\ContactInquiry;
use App\Models\User;
use App\Services\AiBrain\AiBrainPricingEngine;
use App\Services\AiBrain\AiBrainSelfLearningService;
use App\Services\AutomationSettings;
use App\Services\NotificationCenterService;
use App\Services\PortfolioContentService;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dedicated mobile-first API powering the Telegram Admin Mini App (`/tg-admin`).
 * Protected by HMAC-SHA256 `X-Telegram-Init-Data` verification OR Admin session.
 */
class TelegramMiniAppController extends Controller
{
    public function bootstrap(
        Request $request,
        AutomationSettings $automation,
        TelegramBotService $telegram,
        HandleTelegramWebhook $webhookHandler,
        AiBrainPricingEngine $pricingEngine,
        PortfolioContentService $portfolio,
    ): JsonResponse {
        $telegram->syncUpdatesIfPollingMode($webhookHandler);

        $statusFilter = trim((string) $request->query('status', ''));

        $conversations = AiConversation::query()
            ->withCount('messages')
            ->with([
                'messages' => fn ($q) => $q->reorder('id', 'desc')->limit(30),
                'attachments',
            ])
            ->when(
                $statusFilter !== '' && in_array($statusFilter, AiConversation::STATUSES, true),
                fn ($q) => $q->where('status', $statusFilter),
            )
            ->latest('last_message_at')
            ->limit(30)
            ->get();

        $pendingEntries = AiKnowledgeEntry::query()
            ->orderByRaw("CASE WHEN status = 'pending_review' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
            ->latest('updated_at')
            ->limit(25)
            ->get();

        /** @var array{id: string, first_name: string, last_name: string|null, username: string|null}|null $tgUser */
        $tgUser = $request->attributes->get('telegram_miniapp_user');
        $actor = $request->user();
        $adminName = $tgUser !== null
            ? trim($tgUser['first_name'].' '.($tgUser['last_name'] ?? ''))
            : ($actor instanceof User ? $actor->name : $portfolio->profile()->name);

        return response()->json([
            'auth_mode' => (string) $request->attributes->get('telegram_auth_mode', 'admin_session'),
            'admin_name' => $adminName,
            'bot' => [
                'enabled' => $automation->telegramEnabled(),
                'ready' => $automation->isTelegramReady(),
                'username' => $automation->telegramBotUsername(),
                'admin_chat_id' => $automation->telegramAdminChatId(),
                'transport_mode' => $automation->telegramTransportMode(),
                'mini_app_url' => $automation->telegramMiniAppUrl(),
                'webhook_url' => $automation->telegramWebhookUrl(),
                'webhook_info' => $telegram->getWebhookInfo(),
            ],
            'stats' => [
                'human_handoffs' => AiConversation::query()->where('status', AiConversation::STATUS_HUMAN_HANDOFF)->count(),
                'awaiting_permission' => AiConversation::query()->where('status', AiConversation::STATUS_AWAITING_PERMISSION)->count(),
                'ai_active' => AiConversation::query()->where('status', AiConversation::STATUS_AI_ACTIVE)->count(),
                'unread_inquiries' => ContactInquiry::query()->where('status', 'new')->count(),
                'documents_stored' => AiAttachment::query()->count(),
            ],
            'brain_stats' => [
                'approved_entries' => AiKnowledgeEntry::query()->where('status', AiKnowledgeEntry::STATUS_APPROVED)->count(),
                'pending_review' => AiKnowledgeEntry::query()->where('status', AiKnowledgeEntry::STATUS_PENDING)->count(),
                'quarantined_entries' => AiKnowledgeEntry::query()->where('status', AiKnowledgeEntry::STATUS_QUARANTINED)->count(),
            ],
            'conversations' => $conversations->map(static fn (AiConversation $c): array => [
                'id' => $c->id,
                'public_id' => $c->public_id,
                'short_ref' => $c->shortRef(),
                'visitor_name' => $c->visitor_name,
                'visitor_email' => $c->visitor_email,
                'visitor_company' => $c->visitor_company,
                'project_type' => $c->project_type,
                'mode' => $c->mode,
                'locale' => $c->locale,
                'intake_stage' => $c->intake_stage,
                'intake_data' => $c->intake_data ?? [],
                'intake_progress' => $c->intakeProgress(),
                'pricing_estimate' => $pricingEngine->estimate(is_array($c->intake_data) ? $c->intake_data : []),
                'attachments' => $c->attachments->map(static function (AiAttachment $a): array {
                    $row = $a->toPublicArray(includeAdminDownload: true);
                    $row['download_url'] = '/api/v1/telegram-mini-app/attachments/'.$a->public_id.'/download';

                    return $row;
                })->values()->all(),
                'lead_score' => (int) $c->lead_score,
                'budget_range' => $c->budget_range,
                'timeline' => $c->timeline,
                'status' => $c->status,
                'handoff_reason' => $c->handoff_reason,
                'contact_inquiry_id' => $c->contact_inquiry_id,
                'messages_count' => $c->messages_count ?? 0,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'messages' => $c->messages->reverse()->values()->map(static fn (AiMessage $m): array => [
                    'id' => $m->id,
                    'sender_type' => $m->sender_type,
                    'sender_name' => $m->sender_name,
                    'body' => $m->body,
                    'tool_calls' => $m->tool_calls ?? [],
                    'feedback' => $m->feedback,
                    'created_at' => $m->created_at?->toIso8601String(),
                ])->all(),
            ])->values()->all(),
            'brain_entries' => $pendingEntries->map(static fn (AiKnowledgeEntry $e): array => $e->toAdminArray())->values()->all(),
        ]);
    }

    public function reply(
        Request $request,
        AiConversation $conversation,
        TelegramBotService $telegram,
        AiBrainSelfLearningService $learning,
        PortfolioContentService $portfolio,
    ): JsonResponse {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:4000'],
        ]);

        $actor = $request->user();
        $senderName = $actor instanceof User ? $actor->name : $portfolio->profile()->name;
        $replyText = trim((string) $validated['body']);

        $message = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_ADMIN,
            'sender_name' => $senderName,
            'body' => $replyText,
        ]);

        $conversation->forceFill([
            'status' => AiConversation::STATUS_HUMAN_HANDOFF,
            'last_message_at' => now(),
        ])->save();

        // Echo into Telegram thread so Admin's chat stays in sync and replyable
        $echo = $telegram->forwardAdminWebReply($conversation, $senderName, $replyText, 'Mini App');
        if ($echo['ok'] && $echo['message_id'] !== null) {
            $message->forceFill(['telegram_message_id' => $echo['message_id']])->save();
        }

        // Notify signed-in member in real time across Web & Android app
        app(NotificationCenterService::class)->onAdminRepliedToConversation($conversation, $message);

        $learned = $learning->learnFromAdminReply($conversation, $message, $actor instanceof User ? $actor : null);

        return response()->json([
            'message' => $learned !== null
                ? 'Reply delivered live to visitor and distilled into AI Brain.'
                : 'Reply delivered live to visitor.',
            'telegram_synced' => $echo['ok'],
            'reply' => [
                'id' => $message->id,
                'sender_type' => $message->sender_type,
                'sender_name' => $message->sender_name,
                'body' => $message->body,
                'tool_calls' => [],
                'feedback' => null,
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function updateStatus(
        Request $request,
        AiConversation $conversation,
    ): JsonResponse {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(AiConversation::STATUSES)],
        ]);

        $nextStatus = (string) $validated['status'];
        $conversation->forceFill([
            'status' => $nextStatus,
            'last_message_at' => now(),
        ])->save();

        if ($nextStatus === AiConversation::STATUS_RESOLVED) {
            AiMessage::query()->create([
                'conversation_id' => $conversation->id,
                'sender_type' => AiMessage::SENDER_SYSTEM,
                'sender_name' => 'Live Handoff',
                'body' => 'This human support session has been marked resolved. You can continue chatting anytime.',
            ]);
        } elseif ($nextStatus === AiConversation::STATUS_AI_ACTIVE) {
            AiMessage::query()->create([
                'conversation_id' => $conversation->id,
                'sender_type' => AiMessage::SENDER_SYSTEM,
                'sender_name' => 'AI Brain',
                'body' => 'Autonomous AI Brain has resumed this conversation.',
            ]);
        }

        return response()->json([
            'message' => 'Conversation status updated to '.str_replace('_', ' ', $nextStatus).'.',
            'status' => $conversation->status,
        ]);
    }

    public function sync(
        TelegramBotService $telegram,
        HandleTelegramWebhook $webhookHandler,
    ): JsonResponse {
        $result = $telegram->syncUpdates($webhookHandler);

        return response()->json([
            'ok' => $result['ok'],
            'processed' => $result['processed'],
            'replies' => $result['replies'],
            'callbacks' => $result['callbacks'],
            'message' => $result['ok']
                ? ($result['processed'] > 0
                    ? "Synced {$result['processed']} Telegram update(s) ({$result['replies']} replies)."
                    : 'Up to date — no new pending Telegram replies.')
                : ($result['error'] ?? 'Could not sync Telegram updates.'),
        ], $result['ok'] ? 200 : 422);
    }

    public function moderateEntry(
        Request $request,
        AiKnowledgeEntry $entry,
    ): JsonResponse {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(AiKnowledgeEntry::STATUSES)],
        ]);

        $actor = $request->user();
        $entry->status = (string) $validated['status'];
        if ($entry->status === AiKnowledgeEntry::STATUS_APPROVED) {
            $entry->approved_by = $actor instanceof User ? $actor->id : null;
            $entry->approved_at = now();
        }
        $entry->save();

        return response()->json([
            'message' => 'Memory entry marked as '.str_replace('_', ' ', $entry->status).'.',
            'entry' => $entry->toAdminArray(),
        ]);
    }

    public function trainBrain(
        Request $request,
        AiBrainSelfLearningService $learning,
    ): JsonResponse {
        $actor = $request->user();
        $run = $learning->runSelfTrainingCycle('telegram_mini_app', $actor instanceof User ? $actor : null);

        return response()->json([
            'message' => $run->summary ?? 'AI Brain self-training completed.',
            'run' => $run->toAdminArray(),
        ]);
    }

    public function downloadAttachment(AiAttachment $attachment): BinaryFileResponse
    {
        $disk = Storage::disk($attachment->stored_disk ?: 'local');
        $baseDir = realpath($disk->path('assistant-docs'));
        $rawTarget = $disk->path($attachment->stored_path);

        abort_if($baseDir === false || is_link($rawTarget), 404);
        $target = realpath($rawTarget);

        abort_if(
            $target === false
            || ! str_starts_with($target, $baseDir.DIRECTORY_SEPARATOR)
            || ! is_file($target),
            404,
        );

        $safeDownloadName = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($attachment->original_name)) ?: 'client-document.'.$attachment->extension;

        return response()->download($target, $safeDownloadName, [
            'Content-Type' => $attachment->detected_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
