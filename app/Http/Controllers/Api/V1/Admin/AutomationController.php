<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Mcp\McpServer;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\AutomationSettings;
use App\Services\SiteSettings;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Admin console for Laravel AI SDK Concierge, Two-Way Telegram Bot Handoff,
 * MCP Server inspection, and live human-support inbox replies.
 */
class AutomationController extends Controller
{
    public function show(
        Request $request,
        AutomationSettings $automation,
        McpServer $mcp,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json([
            'config' => $automation->adminPayload(),
            'mcp_tools' => $mcp->listTools($actor),
        ]);
    }

    public function updateConfig(
        Request $request,
        SiteSettings $settings,
        AutomationSettings $automation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'ai_enabled' => ['sometimes', 'boolean'],
            'ai_provider' => ['sometimes', 'string', Rule::in(AutomationSettings::AI_PROVIDERS)],
            'ai_model' => ['nullable', 'string', 'max:120'],
            'ai_base_url' => ['nullable', 'url', 'max:255'],
            'ai_api_key' => ['nullable', 'string', 'max:512'],
            'clear_ai_api_key' => ['sometimes', 'boolean'],
            'ai_playbook' => ['nullable', 'string', 'max:3000'],
            'telegram_enabled' => ['sometimes', 'boolean'],
            'telegram_bot_token' => ['nullable', 'string', 'max:256'],
            'clear_telegram_bot_token' => ['sometimes', 'boolean'],
            'telegram_bot_username' => ['nullable', 'string', 'max:80'],
            'telegram_admin_chat_id' => ['nullable', 'string', 'max:64'],
            'mcp_public_enabled' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('ai_provider', $validated)) {
            $settings->set('automation.ai.provider', (string) $validated['ai_provider'], 'automation', $actor->id);
        }
        if (array_key_exists('ai_model', $validated)) {
            $settings->set('automation.ai.model', $validated['ai_model'] ? trim((string) $validated['ai_model']) : null, 'automation', $actor->id);
        }
        if (array_key_exists('ai_base_url', $validated)) {
            $settings->set('automation.ai.base_url', $validated['ai_base_url'] ? trim((string) $validated['ai_base_url']) : null, 'automation', $actor->id);
        }
        if (! empty($validated['clear_ai_api_key'])) {
            $settings->set('automation.ai.api_key', null, 'automation', $actor->id);
        } elseif (! empty($validated['ai_api_key'])) {
            $settings->set('automation.ai.api_key', trim((string) $validated['ai_api_key']), 'automation', $actor->id, true);
        }
        if (array_key_exists('ai_playbook', $validated)) {
            $settings->set('automation.ai.playbook', $validated['ai_playbook'] ? trim((string) $validated['ai_playbook']) : null, 'automation', $actor->id);
        }

        if (! empty($validated['clear_telegram_bot_token'])) {
            $settings->set('automation.telegram.bot_token', null, 'automation', $actor->id);
        } elseif (! empty($validated['telegram_bot_token'])) {
            $settings->set('automation.telegram.bot_token', trim((string) $validated['telegram_bot_token']), 'automation', $actor->id, true);
        }
        if (array_key_exists('telegram_bot_username', $validated)) {
            $settings->set('automation.telegram.bot_username', $validated['telegram_bot_username'] ? ltrim(trim((string) $validated['telegram_bot_username']), '@') : null, 'automation', $actor->id);
        }
        if (array_key_exists('telegram_admin_chat_id', $validated)) {
            $settings->set('automation.telegram.admin_chat_id', $validated['telegram_admin_chat_id'] ? trim((string) $validated['telegram_admin_chat_id']) : null, 'automation', $actor->id);
        }
        if (array_key_exists('mcp_public_enabled', $validated)) {
            $settings->set('automation.mcp.public_enabled', $validated['mcp_public_enabled'] ? '1' : '0', 'automation', $actor->id);
        }

        // Enforce zero-simulation readiness before activating AI or Telegram toggles.
        if (array_key_exists('ai_enabled', $validated)) {
            if ($validated['ai_enabled'] && $automation->aiReadinessErrors() !== []) {
                return response()->json([
                    'message' => 'Cannot enable AI Concierge until real provider credentials are configured.',
                    'errors' => ['ai_enabled' => $automation->aiReadinessErrors()],
                ], 422);
            }
            $settings->set('automation.ai.enabled', $validated['ai_enabled'] ? '1' : '0', 'automation', $actor->id);
        }

        if (array_key_exists('telegram_enabled', $validated)) {
            if ($validated['telegram_enabled'] && $automation->telegramReadinessErrors() !== []) {
                return response()->json([
                    'message' => 'Cannot enable Telegram Bot handoff until Bot Token and Admin Chat ID are configured.',
                    'errors' => ['telegram_enabled' => $automation->telegramReadinessErrors()],
                ], 422);
            }
            $settings->set('automation.telegram.enabled', $validated['telegram_enabled'] ? '1' : '0', 'automation', $actor->id);
        }

        $audit->record($actor, 'automation.config_updated', 'AutomationSettings', 'global', null, [
            'ai_enabled' => $automation->aiEnabled(),
            'ai_provider' => $automation->aiProvider(),
            'telegram_enabled' => $automation->telegramEnabled(),
            'mcp_public_enabled' => $automation->mcpPublicEnabled(),
        ], $request);

        return response()->json([
            'message' => 'AI, Telegram & MCP configuration updated.',
            'config' => $automation->adminPayload(),
        ]);
    }

    public function registerTelegramWebhook(
        Request $request,
        TelegramBotService $telegram,
        SiteSettings $settings,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $botInfo = $telegram->verifyBot();
            if ($botInfo['ok'] && $botInfo['username'] !== null) {
                $settings->set('automation.telegram.bot_username', $botInfo['username'], 'automation', $actor->id);
            }

            $res = $telegram->registerWebhook();
            $audit->record($actor, 'automation.telegram_webhook_registered', 'TelegramBot', 'webhook', null, $res, $request);

            return response()->json([
                'ok' => $res['ok'],
                'message' => $res['ok'] ? 'Telegram webhook registered and verified.' : $res['description'],
                'bot_username' => $botInfo['username'],
            ], $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function sendTelegramTest(
        Request $request,
        TelegramBotService $telegram,
        AutomationSettings $automation,
    ): JsonResponse {
        $chatId = $automation->telegramAdminChatId();
        if ($chatId === null) {
            return response()->json(['ok' => false, 'message' => 'Configure Admin Chat ID first.'], 422);
        }

        $res = $telegram->sendMessage($chatId, '✅ DevFolio Telegram Bot live handoff test succeeded. Replies from this chat route securely to your website.');

        return response()->json([
            'ok' => $res['ok'],
            'message' => $res['ok'] ? 'Test message delivered to your Telegram chat.' : ($res['error'] ?? 'Failed to deliver test message.'),
        ], $res['ok'] ? 200 : 422);
    }

    public function conversations(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));

        $conversations = AiConversation::query()
            ->withCount('messages')
            ->with(['messages' => fn ($q) => $q->reorder('id', 'desc')->limit(25)])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('last_message_at')
            ->paginate(15);

        return response()->json([
            'data' => $conversations->getCollection()->map(static fn (AiConversation $c): array => [
                'id' => $c->id,
                'public_id' => $c->public_id,
                'short_ref' => $c->shortRef(),
                'visitor_name' => $c->visitor_name,
                'visitor_email' => $c->visitor_email,
                'visitor_company' => $c->visitor_company,
                'project_type' => $c->project_type,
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
                    'created_at' => $m->created_at?->toIso8601String(),
                ])->all(),
            ])->values()->all(),
            'meta' => [
                'current_page' => $conversations->currentPage(),
                'last_page' => $conversations->lastPage(),
                'per_page' => $conversations->perPage(),
                'total' => $conversations->total(),
            ],
        ]);
    }

    public function replyConversation(
        Request $request,
        AiConversation $conversation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:4000'],
        ]);

        $message = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_ADMIN,
            'sender_name' => $actor->name,
            'body' => trim((string) $validated['body']),
        ]);

        $conversation->forceFill([
            'status' => AiConversation::STATUS_HUMAN_HANDOFF,
            'last_message_at' => now(),
        ])->save();

        $audit->record($actor, 'assistant.admin_replied', 'AiConversation', $conversation->public_id, null, ['message_id' => $message->id], $request);

        return response()->json([
            'message' => 'Reply sent to customer chat.',
            'reply' => [
                'id' => $message->id,
                'sender_type' => $message->sender_type,
                'sender_name' => $message->sender_name,
                'body' => $message->body,
                'tool_calls' => [],
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function updateConversationStatus(
        Request $request,
        AiConversation $conversation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(AiConversation::STATUSES)],
        ]);

        $oldStatus = $conversation->status;
        $conversation->forceFill([
            'status' => (string) $validated['status'],
            'last_message_at' => now(),
        ])->save();

        $audit->record($actor, 'assistant.status_updated', 'AiConversation', $conversation->public_id, ['status' => $oldStatus], ['status' => $conversation->status], $request);

        return response()->json([
            'message' => 'Conversation status updated.',
            'status' => $conversation->status,
        ]);
    }
}
