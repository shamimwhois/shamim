<?php

namespace App\Services\Telegram;

use App\Models\AiConversation;
use App\Services\AutomationSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Real Telegram Bot API client (zero simulation) powering two-way human
 * handoff notifications, live visitor message forwarding, and signed webhook verification.
 */
class TelegramBotService
{
    public function __construct(
        private readonly AutomationSettings $automation,
    ) {}

    public function verifyWebhookSecret(Request $request): bool
    {
        $header = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        $expected = $this->automation->telegramWebhookSecret();

        return $header !== '' && hash_equals($expected, $header);
    }

    public function isAllowedAdminChat(string $chatId): bool
    {
        $configured = $this->automation->telegramAdminChatId();

        return $configured !== null && hash_equals($configured, trim($chatId));
    }

    /**
     * Send an explicit-consent handoff briefing to the owner's Telegram chat.
     *
     * @param  list<array{sender: string, body: string}>  $recentMessages
     * @return array{ok: bool, message_id: int|null, error: string|null}
     */
    public function notifyHandoff(AiConversation $conversation, array $recentMessages = []): array
    {
        $chatId = $this->automation->telegramAdminChatId();
        if (! $this->automation->isTelegramReady() || $chatId === null) {
            return ['ok' => false, 'message_id' => null, 'error' => 'Telegram Bot is not enabled or configured.'];
        }

        $lines = [
            "🚨 Human Support Handoff [{$conversation->shortRef()}]",
            'Visitor: '.($conversation->visitor_name ?: 'Anonymous'),
            'Email: '.($conversation->visitor_email ?: 'Not provided'),
        ];

        if (filled($conversation->visitor_company)) {
            $lines[] = 'Company: '.$conversation->visitor_company;
        }
        if (filled($conversation->budget_range)) {
            $lines[] = 'Budget: '.$conversation->budget_range;
        }
        if (filled($conversation->timeline)) {
            $lines[] = 'Timeline: '.$conversation->timeline;
        }
        if (filled($conversation->handoff_reason)) {
            $lines[] = 'Reason: '.$conversation->handoff_reason;
        }

        if ($recentMessages !== []) {
            $lines[] = '';
            $lines[] = 'Recent transcript:';
            foreach (array_slice($recentMessages, -5) as $entry) {
                $snippet = mb_strimwidth(trim($entry['body']), 0, 260, '…');
                $lines[] = "• {$entry['sender']}: {$snippet}";
            }
        }

        $lines[] = '';
        $lines[] = "Reply directly to this message (or send `/reply {$conversation->shortRef()} <message>`) to respond live on the site. Send `/resolve {$conversation->shortRef()}` to close.";

        return $this->sendMessage($chatId, implode("\n", $lines));
    }

    /**
     * Forward a visitor follow-up message while in active human handoff mode.
     *
     * @return array{ok: bool, message_id: int|null, error: string|null}
     */
    public function forwardVisitorMessage(AiConversation $conversation, string $body): array
    {
        $chatId = $conversation->telegram_chat_id ?: $this->automation->telegramAdminChatId();
        if (! $this->automation->isTelegramReady() || $chatId === null) {
            return ['ok' => false, 'message_id' => null, 'error' => 'Telegram Bot is not active.'];
        }

        $sender = $conversation->visitor_name ?: 'Visitor';
        $text = "💬 [{$conversation->shortRef()}] {$sender}:\n{$body}";

        return $this->sendMessage($chatId, $text, $conversation->telegram_thread_message_id);
    }

    /**
     * @return array{ok: bool, message_id: int|null, error: string|null}
     */
    public function sendMessage(string $chatId, string $text, ?int $replyToMessageId = null): array
    {
        $token = $this->automation->telegramBotToken();
        if ($token === null) {
            return ['ok' => false, 'message_id' => null, 'error' => 'Telegram bot token is not configured.'];
        }

        $payload = [
            'chat_id' => $chatId,
            'text' => mb_strimwidth($text, 0, 4000, '…'),
            'disable_web_page_preview' => true,
        ];

        if ($replyToMessageId !== null && $replyToMessageId > 0) {
            $payload['reply_to_message_id'] = $replyToMessageId;
        }

        $response = Http::timeout(12)
            ->acceptJson()
            ->post("https://api.telegram.org/bot{$token}/sendMessage", $payload);

        if (! $response->successful() || ! $response->json('ok')) {
            return [
                'ok' => false,
                'message_id' => null,
                'error' => (string) ($response->json('description') ?? 'Telegram API error (HTTP '.$response->status().')'),
            ];
        }

        $messageId = $response->json('result.message_id');

        return [
            'ok' => true,
            'message_id' => is_numeric($messageId) ? (int) $messageId : null,
            'error' => null,
        ];
    }

    /**
     * Register the signed webhook URL with Telegram Bot API (`setWebhook`).
     *
     * @return array{ok: bool, description: string}
     */
    public function registerWebhook(): array
    {
        $token = $this->automation->telegramBotToken();
        if ($token === null) {
            throw new RuntimeException('Configure an encrypted Telegram Bot Token before registering the webhook.');
        }

        $url = $this->automation->telegramWebhookUrl();
        $secret = $this->automation->telegramWebhookSecret();

        $response = Http::timeout(12)
            ->acceptJson()
            ->post("https://api.telegram.org/bot{$token}/setWebhook", [
                'url' => $url,
                'secret_token' => $secret,
                'allowed_updates' => ['message'],
                'drop_pending_updates' => false,
            ]);

        return [
            'ok' => $response->successful() && (bool) $response->json('ok'),
            'description' => (string) ($response->json('description') ?? 'HTTP '.$response->status()),
        ];
    }

    /**
     * Verify bot token connectivity via Telegram `getMe`.
     *
     * @return array{ok: bool, username: string|null, description: string}
     */
    public function verifyBot(): array
    {
        $token = $this->automation->telegramBotToken();
        if ($token === null) {
            return ['ok' => false, 'username' => null, 'description' => 'Telegram bot token is missing.'];
        }

        $response = Http::timeout(10)
            ->acceptJson()
            ->get("https://api.telegram.org/bot{$token}/getMe");

        if (! $response->successful() || ! $response->json('ok')) {
            return [
                'ok' => false,
                'username' => null,
                'description' => (string) ($response->json('description') ?? 'HTTP '.$response->status()),
            ];
        }

        $username = $response->json('result.username');

        return [
            'ok' => true,
            'username' => is_string($username) ? $username : null,
            'description' => 'Bot verified successfully.',
        ];
    }
}
