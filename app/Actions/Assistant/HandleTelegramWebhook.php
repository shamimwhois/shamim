<?php

namespace App\Actions\Assistant;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\PortfolioContentService;
use App\Services\Telegram\TelegramBotService;

class HandleTelegramWebhook
{
    public function __construct(
        private readonly TelegramBotService $telegram,
        private readonly PortfolioContentService $portfolio,
    ) {}

    /**
     * Process an authenticated inbound Telegram Bot update from the owner's admin chat.
     *
     * Supports:
     * - Replying directly to a handoff notification message (matches `telegram_thread_message_id`)
     * - `/reply CONV-XXXXXX <message>`
     * - `/resolve CONV-XXXXXX` (or replying `/resolve` to a thread)
     * - `/status` (lists currently active human-handoff threads)
     *
     * @param  array<string, mixed>  $update
     * @return array{action: string, conversation_id?: int}
     */
    public function handle(array $update): array
    {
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
        $text = trim((string) ($message['text'] ?? ''));

        if ($text === '') {
            return ['action' => 'ignored_empty_text'];
        }

        // Idempotency guard: never duplicate an already-processed Telegram message.
        if ($telegramMessageId !== null && AiMessage::query()->where('telegram_message_id', $telegramMessageId)->exists()) {
            return ['action' => 'duplicate_ignored'];
        }

        if ($text === '/status') {
            $active = AiConversation::query()
                ->where('status', AiConversation::STATUS_HUMAN_HANDOFF)
                ->latest('last_message_at')
                ->limit(10)
                ->get();

            $reply = $active->isEmpty()
                ? '✅ No active human-handoff conversations right now.'
                : "📋 Active Handoffs:\n".$active->map(static fn (AiConversation $c): string => sprintf(
                    '• %s — %s (%s)',
                    $c->shortRef(),
                    $c->visitor_name ?: 'Visitor',
                    $c->visitor_email ?: 'no email',
                ))->implode("\n");

            $this->telegram->sendMessage($chatId, $reply);

            return ['action' => 'status_sent'];
        }

        $replyToId = isset($message['reply_to_message']['message_id']) && is_numeric($message['reply_to_message']['message_id'])
            ? (int) $message['reply_to_message']['message_id']
            : null;

        // Parse optional `/resolve [CONV-XXXXXX]`
        if (preg_match('/^\/resolve(?:\s+(CONV-[A-Z0-9]{4,10}))?$/i', $text, $resolveMatch) === 1) {
            $conversation = $this->resolveTargetConversation($resolveMatch[1] ?? null, $replyToId);
            if ($conversation === null) {
                $this->telegram->sendMessage($chatId, '⚠️ Could not match a conversation to resolve. Reply directly to a thread or use `/resolve CONV-XXXXXX`.');

                return ['action' => 'conversation_not_found'];
            }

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

        // Parse optional `/reply CONV-XXXXXX <message>`
        $explicitRef = null;
        $replyBody = $text;
        if (preg_match('/^\/reply\s+(CONV-[A-Z0-9]{4,10})\s+(.+)$/is', $text, $replyMatch) === 1) {
            $explicitRef = strtoupper($replyMatch[1]);
            $replyBody = trim($replyMatch[2]);
        }

        $conversation = $this->resolveTargetConversation($explicitRef, $replyToId);
        if ($conversation === null) {
            $this->telegram->sendMessage($chatId, '⚠️ No matching handoff thread found. Reply directly to a handoff alert or run `/reply CONV-XXXXXX your message`.');

            return ['action' => 'conversation_not_found'];
        }

        $ownerName = $this->portfolio->profile()->name;

        AiMessage::query()->create([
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

        return ['action' => 'replied', 'conversation_id' => $conversation->id];
    }

    private function resolveTargetConversation(?string $shortRef, ?int $replyToMessageId): ?AiConversation
    {
        if ($shortRef !== null && $shortRef !== '') {
            $suffix = strtolower(str_replace('CONV-', '', strtoupper($shortRef)));

            $candidates = AiConversation::query()
                ->latest('last_message_at')
                ->limit(50)
                ->get();

            foreach ($candidates as $candidate) {
                if (strtolower(substr($candidate->public_id, -strlen($suffix))) === $suffix) {
                    return $candidate;
                }
            }
        }

        if ($replyToMessageId !== null) {
            $byThread = AiConversation::query()
                ->where('telegram_thread_message_id', $replyToMessageId)
                ->first();

            if ($byThread !== null) {
                return $byThread;
            }
        }

        // If exactly one human_handoff conversation is currently open, route cleanly to it.
        $open = AiConversation::query()
            ->where('status', AiConversation::STATUS_HUMAN_HANDOFF)
            ->latest('last_message_at')
            ->limit(2)
            ->get();

        return $open->count() === 1 ? $open->first() : null;
    }
}
