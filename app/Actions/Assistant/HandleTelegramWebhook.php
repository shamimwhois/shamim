<?php

declare(strict_types=1);

namespace App\Actions\Assistant;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\AiBrain\AiBrainPricingEngine;
use App\Services\AiBrain\AiBrainSelfLearningService;
use App\Services\PortfolioContentService;
use App\Services\Telegram\TelegramBotService;

class HandleTelegramWebhook
{
    public function __construct(
        private readonly TelegramBotService $telegram,
        private readonly PortfolioContentService $portfolio,
        private readonly AiBrainSelfLearningService $learning,
    ) {}

    /**
     * Process an authenticated inbound Telegram Bot update (`message` or `callback_query`)
     * from the owner's configured Admin Chat ID.
     *
     * Supports:
     * - Swipe-replying to ANY handoff alert, forwarded visitor message, OR admin sync echo
     * - Inline buttons (`✅ Resolve`, `🤖 Resume AI`, `📋 Brief`) via `callback_query`
     * - `/reply CONV-XXXXXX <message>` or `CONV-XXXXXX <message>`
     * - `/resolve [CONV-XXXXXX]`
     * - `/ai [CONV-XXXXXX]` (returns conversation back to autonomous AI Brain mode)
     * - `/status` and `/help`
     *
     * @param  array<string, mixed>  $update
     * @return array{action: string, conversation_id?: int}
     */
    public function handle(array $update): array
    {
        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            /** @var array<string, mixed> $callback */
            $callback = $update['callback_query'];

            return $this->handleCallbackQuery($callback);
        }

        $message = $update['message'] ?? null;
        if (! is_array($message)) {
            return ['action' => 'ignored_non_message'];
        }

        $chatId = (string) ($message['chat']['id'] ?? '');
        if ($chatId === '' || ! $this->telegram->isAllowedAdminChat($chatId)) {
            return ['action' => 'rejected_unauthorized_chat'];
        }

        $telegramMessageId = isset($message['message_id']) && is_numeric($message['message_id'])
            ? (int) $message['message_id']
            : null;
        $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));

        if ($text === '') {
            return ['action' => 'ignored_empty_text'];
        }

        // Idempotency guard: never duplicate an already-processed Telegram message.
        if ($telegramMessageId !== null && AiMessage::query()->where('telegram_message_id', $telegramMessageId)->exists()) {
            return ['action' => 'duplicate_ignored'];
        }

        if (preg_match('/^\/(start|help)(?:@\S+)?$/i', $text) === 1) {
            $help = implode("\n", [
                '🤖 Shamim Admin Support Bot — Quick Guide',
                '• Swipe-reply to any visitor alert or follow-up message to answer live on the website.',
                '• /status — View all active handoff threads',
                '• /reply CONV-XXXXXX <message> — Send a direct reply',
                '• /resolve [CONV-XXXXXX] — Mark a thread resolved',
                '• /ai [CONV-XXXXXX] — Hand a thread back to AI Brain',
                '• /brief [CONV-XXXXXX] — View full scope, estimate & docs',
            ]);
            $this->telegram->sendMessage($chatId, $help);

            return ['action' => 'help_sent'];
        }

        if (preg_match('/^\/status(?:@\S+)?$/i', $text) === 1) {
            return $this->sendActiveStatusList($chatId);
        }

        $replyToMessage = is_array($message['reply_to_message'] ?? null) ? $message['reply_to_message'] : null;
        $replyToId = isset($replyToMessage['message_id']) && is_numeric($replyToMessage['message_id'])
            ? (int) $replyToMessage['message_id']
            : null;
        $replyToText = is_string($replyToMessage['text'] ?? null) ? $replyToMessage['text'] : null;

        // `/resolve [CONV-XXXXXX]`
        if (preg_match('/^\/resolve(?:@\S+)?(?:\s+#?(CONV-[A-Z0-9]{4,10}))?$/i', $text, $resolveMatch) === 1) {
            $conversation = $this->resolveTargetConversation($resolveMatch[1] ?? null, $replyToId, $replyToText);
            if ($conversation === null) {
                $this->telegram->sendMessage($chatId, '⚠️ Could not match a conversation to resolve. Reply directly to a thread or use /resolve CONV-XXXXXX.');

                return ['action' => 'conversation_not_found'];
            }

            return $this->markResolved($conversation, $chatId, $telegramMessageId);
        }

        // `/ai [CONV-XXXXXX]` — hand thread back to autonomous AI Brain mode
        if (preg_match('/^\/ai(?:@\S+)?(?:\s+#?(CONV-[A-Z0-9]{4,10}))?$/i', $text, $aiMatch) === 1) {
            $conversation = $this->resolveTargetConversation($aiMatch[1] ?? null, $replyToId, $replyToText);
            if ($conversation === null) {
                $this->telegram->sendMessage($chatId, '⚠️ Could not match a conversation. Reply directly to a thread or use /ai CONV-XXXXXX.');

                return ['action' => 'conversation_not_found'];
            }

            return $this->resumeAiMode($conversation, $chatId, $telegramMessageId);
        }

        // `/brief [CONV-XXXXXX]` — send full brief, pricing breakdown & doc list
        if (preg_match('/^\/brief(?:@\S+)?(?:\s+#?(CONV-[A-Z0-9]{4,10}))?$/i', $text, $briefMatch) === 1) {
            $conversation = $this->resolveTargetConversation($briefMatch[1] ?? null, $replyToId, $replyToText);
            if ($conversation === null) {
                $this->telegram->sendMessage($chatId, '⚠️ Could not find a conversation brief. Use /brief CONV-XXXXXX.');

                return ['action' => 'conversation_not_found'];
            }

            $this->sendBriefSummary($conversation, $chatId);

            return ['action' => 'brief_sent', 'conversation_id' => $conversation->id];
        }

        // Parse `/reply CONV-XXXXXX <message>` OR `#CONV-XXXXXX <message>`
        $explicitRef = null;
        $replyBody = $text;
        if (preg_match('/^\/reply(?:@\S+)?\s+#?(CONV-[A-Z0-9]{4,10})\s+(.+)$/is', $text, $replyMatch) === 1) {
            $explicitRef = strtoupper($replyMatch[1]);
            $replyBody = trim($replyMatch[2]);
        } elseif (preg_match('/^#?(CONV-[A-Z0-9]{4,10})[\s:–—-]+(.+)$/is', $text, $inlineMatch) === 1) {
            $explicitRef = strtoupper($inlineMatch[1]);
            $replyBody = trim($inlineMatch[2]);
        }

        $conversation = $this->resolveTargetConversation($explicitRef, $replyToId, $replyToText);
        if ($conversation === null) {
            $activeList = AiConversation::query()
                ->where('status', AiConversation::STATUS_HUMAN_HANDOFF)
                ->latest('last_message_at')
                ->limit(5)
                ->get();

            $hint = $activeList->isNotEmpty()
                ? "\n\nOpen threads:\n".$activeList->map(static fn (AiConversation $c): string => "• /reply {$c->shortRef()} <your message> ({$c->visitor_name})")->implode("\n")
                : "\n\nTip: Reply directly to a visitor handoff alert, or run /status to see open threads.";

            $this->telegram->sendMessage($chatId, '⚠️ No matching handoff thread found.'.$hint);

            return ['action' => 'conversation_not_found'];
        }

        $ownerName = $this->portfolio->profile()->name;

        $savedReply = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_ADMIN,
            'sender_name' => $ownerName,
            'body' => $replyBody,
            'telegram_message_id' => $telegramMessageId,
        ]);

        $conversation->forceFill([
            'status' => AiConversation::STATUS_HUMAN_HANDOFF,
            'telegram_chat_id' => $chatId,
            'last_message_at' => now(),
        ])->save();

        // Auto-learn from Shamim's verified Telegram reply (PII-scrubbed & OWASP ASI06 safe)
        $learned = $this->learning->learnFromAdminReply($conversation, $savedReply, null);

        $visitorLabel = $conversation->visitor_name ?: 'Visitor';
        $receipt = "✅ Delivered live to {$visitorLabel} [{$conversation->shortRef()}]"
            .($learned !== null ? ' · 🧠 Learned by AI Brain' : '');
        $this->telegram->sendMessage($chatId, $receipt, $telegramMessageId);

        return ['action' => 'replied', 'conversation_id' => $conversation->id];
    }

    /**
     * Handle inline keyboard taps (`✅ Resolve`, `🤖 Resume AI`, `📋 Brief`).
     *
     * @param  array<string, mixed>  $callback
     * @return array{action: string, conversation_id?: int}
     */
    private function handleCallbackQuery(array $callback): array
    {
        $callbackId = is_string($callback['id'] ?? null) ? $callback['id'] : '';
        $message = is_array($callback['message'] ?? null) ? $callback['message'] : [];
        $chatId = (string) ($message['chat']['id'] ?? ($callback['from']['id'] ?? ''));

        if ($chatId === '' || ! $this->telegram->isAllowedAdminChat($chatId)) {
            if ($callbackId !== '') {
                $this->telegram->answerCallbackQuery($callbackId, 'Unauthorized chat.', true);
            }

            return ['action' => 'rejected_unauthorized_chat'];
        }

        $data = is_string($callback['data'] ?? null) ? trim($callback['data']) : '';
        if (preg_match('/^tg:(resolve|resume_ai|brief):(CONV-[A-Z0-9]{4,10})$/i', $data, $m) !== 1) {
            if ($callbackId !== '') {
                $this->telegram->answerCallbackQuery($callbackId, 'Unknown action.');
            }

            return ['action' => 'callback_ignored'];
        }

        $verb = strtolower($m[1]);
        $shortRef = strtoupper($m[2]);
        $conversation = $this->resolveTargetConversation($shortRef, null, null);

        if ($conversation === null) {
            $this->telegram->answerCallbackQuery($callbackId, "Conversation {$shortRef} not found.", true);

            return ['action' => 'conversation_not_found'];
        }

        if ($verb === 'resolve') {
            $this->markResolved($conversation, $chatId, null);
            $this->telegram->answerCallbackQuery($callbackId, "Marked {$shortRef} resolved.");

            return ['action' => 'callback_resolved', 'conversation_id' => $conversation->id];
        }

        if ($verb === 'resume_ai') {
            $this->resumeAiMode($conversation, $chatId, null);
            $this->telegram->answerCallbackQuery($callbackId, "AI Brain resumed for {$shortRef}.");

            return ['action' => 'callback_resumed_ai', 'conversation_id' => $conversation->id];
        }

        $this->sendBriefSummary($conversation, $chatId);
        $this->telegram->answerCallbackQuery($callbackId, "Brief sent for {$shortRef}.");

        return ['action' => 'callback_brief_sent', 'conversation_id' => $conversation->id];
    }

    /**
     * @return array{action: string}
     */
    private function sendActiveStatusList(string $chatId): array
    {
        $active = AiConversation::query()
            ->where('status', AiConversation::STATUS_HUMAN_HANDOFF)
            ->latest('last_message_at')
            ->limit(10)
            ->get();

        if ($active->isEmpty()) {
            $this->telegram->sendMessage($chatId, '✅ No active human-handoff conversations right now.');

            return ['action' => 'status_sent'];
        }

        $lines = ['📋 Active Live Handoffs:'];
        foreach ($active as $c) {
            $lines[] = sprintf(
                '• %s — %s (%s) · Score %d/100',
                $c->shortRef(),
                $c->visitor_name ?: 'Visitor',
                $c->visitor_email ?: 'no email',
                (int) $c->lead_score,
            );
        }
        $lines[] = '';
        $lines[] = 'Use /reply CONV-XXXXXX <message>, /resolve CONV-XXXXXX, or /ai CONV-XXXXXX.';

        $first = $active->first();
        $markup = $this->telegram->buildConversationInlineKeyboard($first);
        $this->telegram->sendMessage($chatId, implode("\n", $lines), null, $markup);

        return ['action' => 'status_sent'];
    }

    /**
     * @return array{action: string, conversation_id: int}
     */
    private function markResolved(AiConversation $conversation, string $chatId, ?int $telegramMessageId): array
    {
        $conversation->forceFill([
            'status' => AiConversation::STATUS_RESOLVED,
            'last_message_at' => now(),
        ])->save();

        AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_SYSTEM,
            'sender_name' => 'Live Handoff',
            'body' => 'This human support session has been marked resolved. You can continue chatting anytime.',
            'telegram_message_id' => $telegramMessageId,
        ]);

        $this->telegram->sendMessage($chatId, "✅ Marked {$conversation->shortRef()} as resolved.");

        return ['action' => 'resolved', 'conversation_id' => $conversation->id];
    }

    /**
     * @return array{action: string, conversation_id: int}
     */
    private function resumeAiMode(AiConversation $conversation, string $chatId, ?int $telegramMessageId): array
    {
        $conversation->forceFill([
            'status' => AiConversation::STATUS_AI_ACTIVE,
            'last_message_at' => now(),
        ])->save();

        AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_SYSTEM,
            'sender_name' => 'AI Brain',
            'body' => 'Autonomous AI Brain is active again for this thread. Ask anything or request human handoff anytime.',
            'telegram_message_id' => $telegramMessageId,
        ]);

        $this->telegram->sendMessage($chatId, "🤖 Returned {$conversation->shortRef()} back to AI Brain mode.");

        return ['action' => 'resumed_ai', 'conversation_id' => $conversation->id];
    }

    private function sendBriefSummary(AiConversation $conversation, string $chatId): void
    {
        /** @var array<string, mixed> $intake */
        $intake = is_array($conversation->intake_data) ? $conversation->intake_data : [];
        $pricing = app(AiBrainPricingEngine::class)->estimate($intake);
        $docs = $conversation->attachments()->get(['original_name', 'scan_status', 'size_bytes']);

        $lines = [
            "📋 Brief Snapshot [{$conversation->shortRef()}]",
            'Status: '.strtoupper(str_replace('_', ' ', $conversation->status)),
            'Client: '.($conversation->visitor_name ?: 'Anonymous')
                .($conversation->visitor_email ? " <{$conversation->visitor_email}>" : ''),
            'Lead Score: '.(int) $conversation->lead_score.'/100',
        ];

        if (is_string($intake['project_title'] ?? null) && $intake['project_title'] !== '') {
            $lines[] = 'Project: '.$intake['project_title'];
        }
        if (is_string($intake['platform'] ?? null) && $intake['platform'] !== '') {
            $lines[] = 'Platform: '.$intake['platform'];
        }
        if ($pricing['ready']) {
            $lines[] = "Dynamic Estimate: {$pricing['formatted_usd']} ({$pricing['formatted_bdt']}) · {$pricing['formatted_timeline']}";
        }
        if (is_array($intake['features'] ?? null) && $intake['features'] !== []) {
            $lines[] = 'Features: '.implode(', ', array_slice(array_map('strval', $intake['features']), 0, 8));
        }
        if ($docs->isNotEmpty()) {
            $docNames = $docs->map(static fn ($d): string => "{$d->original_name} ({$d->scan_status})")->implode(', ');
            $lines[] = "Stored Docs ({$docs->count()}): {$docNames}";
        }

        $this->telegram->sendMessage($chatId, implode("\n", $lines), null, $this->telegram->buildConversationInlineKeyboard($conversation));
    }

    private function resolveTargetConversation(
        ?string $shortRef,
        ?int $replyToMessageId,
        ?string $replyToText = null,
    ): ?AiConversation {
        // 1. Explicit short reference (e.g. CONV-EMD12Q)
        if ($shortRef !== null && $shortRef !== '') {
            $found = $this->findByShortRef($shortRef);
            if ($found !== null) {
                return $found;
            }
        }

        // 2. Direct swipe-reply matching EITHER initial handoff alert OR ANY forwarded visitor/admin message!
        if ($replyToMessageId !== null) {
            $byThread = AiConversation::query()
                ->where('telegram_thread_message_id', $replyToMessageId)
                ->first();

            if ($byThread !== null) {
                return $byThread;
            }

            $messageConvId = AiMessage::query()
                ->where('telegram_message_id', $replyToMessageId)
                ->value('conversation_id');

            if (is_numeric($messageConvId)) {
                $byMsg = AiConversation::query()->find((int) $messageConvId);
                if ($byMsg !== null) {
                    return $byMsg;
                }
            }
        }

        // 3. Extract `[CONV-XXXXXX]` embedded in the replied-to Telegram message text
        if (
            is_string($replyToText)
            && preg_match('/\b(CONV-[A-Z0-9]{4,10})\b/i', $replyToText, $refMatch) === 1
        ) {
            $foundFromReply = $this->findByShortRef($refMatch[1]);
            if ($foundFromReply !== null) {
                return $foundFromReply;
            }
        }

        // 4. Single active human-handoff thread fallback
        $open = AiConversation::query()
            ->where('status', AiConversation::STATUS_HUMAN_HANDOFF)
            ->latest('last_message_at')
            ->limit(2)
            ->get();

        return $open->count() === 1 ? $open->first() : null;
    }

    private function findByShortRef(string $shortRef): ?AiConversation
    {
        $suffix = strtolower(str_replace('CONV-', '', strtoupper(trim($shortRef))));
        if ($suffix === '') {
            return null;
        }

        $candidates = AiConversation::query()
            ->latest('last_message_at')
            ->limit(100)
            ->get();

        foreach ($candidates as $candidate) {
            if (strtolower(substr($candidate->public_id, -strlen($suffix))) === $suffix) {
                return $candidate;
            }
        }

        return null;
    }
}
