<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Actions\Assistant\HandleTelegramWebhook;
use App\Models\AiConversation;
use App\Models\ContactInquiry;
use App\Models\CustomerReview;
use App\Models\Order;
use App\Services\AiBrain\AiBrainPricingEngine;
use App\Services\AutomationSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Real Telegram Bot API client (zero simulation) powering two-way human handoff
 * notifications, live visitor message forwarding, signed webhooks, automatic
 * localhost `getUpdates` polling sync, inline callbacks, and Telegram Mini App setup.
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
     * Send an explicit-consent handoff briefing to the owner's Telegram chat
     * with live pricing estimate, document count, and interactive inline controls.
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

        $memberBadge = $conversation->user_id !== null ? " [Verified Member #{$conversation->user_id}]" : '';
        $lines = [
            "🚨 Human Support Handoff [{$conversation->shortRef()}]{$memberBadge}",
            'Visitor: '.($conversation->visitor_name ?: 'Anonymous'),
            'Email: '.($conversation->visitor_email ?: 'Not provided'),
        ];

        if (filled($conversation->visitor_company)) {
            $lines[] = 'Company: '.$conversation->visitor_company;
        }

        /** @var array<string, mixed> $intake */
        $intake = is_array($conversation->intake_data) ? $conversation->intake_data : [];
        $pricing = app(AiBrainPricingEngine::class)->estimate($intake);
        if ($pricing['ready']) {
            $lines[] = "Estimate: {$pricing['formatted_usd']} ({$pricing['formatted_bdt']})";
        } elseif (filled($conversation->budget_range)) {
            $lines[] = 'Budget: '.$conversation->budget_range;
        }

        if (filled($conversation->timeline)) {
            $lines[] = 'Timeline: '.$conversation->timeline;
        }
        if (filled($conversation->handoff_reason)) {
            $lines[] = 'Reason: '.$conversation->handoff_reason;
        }

        $docCount = $conversation->attachments()->count();
        if ($docCount > 0) {
            $lines[] = "Attached Docs: {$docCount} private file(s) stored on bot";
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
        $lines[] = '💬 Just type your reply directly in this chat (no /reply needed!) — or swipe-reply / tap "💬 Reply Here" when juggling multiple threads.';

        $result = $this->sendMessage(
            $chatId,
            implode("\n", $lines),
            null,
            $this->buildConversationInlineKeyboard($conversation),
        );

        if ($result['ok']) {
            $this->automation->setTelegramActiveConversation($conversation->id);
        }

        return $result;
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
        $text = "💬 [{$conversation->shortRef()}] {$sender}:\n{$body}\n\n✨ Type directly here to reply live (no /reply needed).";

        $result = $this->sendMessage(
            $chatId,
            $text,
            $conversation->telegram_thread_message_id,
            $this->buildConversationInlineKeyboard($conversation),
        );

        if ($result['ok']) {
            $this->automation->setTelegramActiveConversation($conversation->id);
        }

        return $result;
    }

    /**
     * Mirror an Admin reply sent from Web Inbox or Telegram Mini App into the
     * owner's Telegram thread so all devices remain synchronized and replyable.
     *
     * @return array{ok: bool, message_id: int|null, error: string|null}
     */
    public function forwardAdminWebReply(
        AiConversation $conversation,
        string $adminName,
        string $body,
        string $source = 'Web Inbox',
    ): array {
        $chatId = $conversation->telegram_chat_id ?: $this->automation->telegramAdminChatId();
        if (! $this->automation->isTelegramReady() || $chatId === null) {
            return ['ok' => false, 'message_id' => null, 'error' => 'Telegram Bot is not active.'];
        }

        $visitor = $conversation->visitor_name ?: 'Visitor';
        $text = "📤 [{$conversation->shortRef()}] {$adminName} ({$source} → {$visitor}):\n{$body}";

        $result = $this->sendMessage($chatId, $text, $conversation->telegram_thread_message_id);

        if ($result['ok']) {
            $this->automation->setTelegramActiveConversation($conversation->id);
        }

        return $result;
    }

    /**
     * Alert the owner on Telegram whenever a customer submits a new satisfaction rating or review.
     *
     * @return array{ok: bool, message_id: int|null, error: string|null}
     */
    public function notifyNewReview(CustomerReview $review): array
    {
        $chatId = $this->automation->telegramAdminChatId();
        if (! $this->automation->isTelegramReady() || $chatId === null) {
            return ['ok' => false, 'message_id' => null, 'error' => 'Telegram Bot is not active.'];
        }

        $stars = str_repeat('★', max(1, min(5, $review->rating))).str_repeat('☆', max(0, 5 - $review->rating));
        $badge = $review->is_verified ? '✅ Verified' : '⏳ Pending verification';
        $statusLabel = $review->status === CustomerReview::STATUS_APPROVED ? 'Live immediately' : 'Queued for moderation';
        $company = filled($review->reviewer_company) ? " ({$review->reviewer_company})" : '';
        $excerpt = mb_strimwidth(trim($review->body), 0, 260, '…');

        $lines = [
            "⭐ New Customer Review ({$review->rating}/5) {$stars}",
            "Client: {$review->reviewer_name}{$company}",
            "Category: {$review->categoryLabel()} · {$badge}",
            "Status: {$statusLabel}",
            "Headline: \"{$review->headline}\"",
            '',
            $excerpt,
            '',
            'Moderate & reply: '.url('/admin/reviews'),
        ];

        return $this->sendMessage($chatId, implode("\n", $lines));
    }

    /**
     * Notify the owner on Telegram when a signed-in member starts chatting or leaves the chat window.
     *
     * @return array{ok: bool, message_id: int|null, error: string|null}
     */
    public function notifyMemberChatActivity(AiConversation $conversation, string $event = 'joined'): array
    {
        $chatId = $this->automation->telegramAdminChatId();
        if (! $this->automation->isTelegramReady() || $chatId === null) {
            return ['ok' => false, 'message_id' => null, 'error' => 'Telegram Bot is not active.'];
        }

        $memberName = $conversation->visitor_name ?: 'Signed-In Member';
        $memberEmail = $conversation->visitor_email ?: 'No email';
        $userIdTag = $conversation->user_id !== null ? "Member #{$conversation->user_id}" : 'Guest';
        $ordersCount = $conversation->user_id !== null
            ? Order::query()->where('user_id', $conversation->user_id)->count()
            : 0;

        if ($event === 'left') {
            $lines = [
                "⚪ Member Left Chat [{$conversation->shortRef()}]",
                "User: {$memberName} ({$memberEmail}) · {$userIdTag}",
                'Status: Visitor is no longer active in the chat window.',
                'Open Inbox: '.url('/admin/automation'),
            ];

            return $this->sendMessage($chatId, implode("\n", $lines), $conversation->telegram_thread_message_id);
        }

        $lines = [
            "🟢 Signed-In Member Started Chat [{$conversation->shortRef()}]",
            "User: {$memberName} ({$memberEmail}) · {$userIdTag}",
            "Account Orders: {$ordersCount} · Topic: {$conversation->project_type}",
            'Status: Active in chat right now (pre-chat form skipped automatically).',
            '💬 Just type your message directly here to join live (no /reply needed!) · Inbox: '.url('/admin/automation'),
        ];

        $result = $this->sendMessage(
            $chatId,
            implode("\n", $lines),
            null,
            $this->buildConversationInlineKeyboard($conversation),
        );

        if ($result['ok']) {
            $this->automation->setTelegramActiveConversation($conversation->id);

            if ($result['message_id'] !== null && $conversation->telegram_thread_message_id === null) {
                $conversation->forceFill([
                    'telegram_chat_id' => $chatId,
                    'telegram_thread_message_id' => $result['message_id'],
                ])->save();
            }
        }

        return $result;
    }

    /**
     * Alert the owner on Telegram whenever a new multi-role hiring or project inquiry arrives.
     *
     * @return array{ok: bool, message_id: int|null, error: string|null}
     */
    public function notifyNewInquiry(ContactInquiry $inquiry): array
    {
        $chatId = $this->automation->telegramAdminChatId();
        if (! $this->automation->isTelegramReady() || $chatId === null) {
            return ['ok' => false, 'message_id' => null, 'error' => 'Telegram Bot is not active.'];
        }

        $lines = [
            "📩 New {$inquiry->type->label()} Inquiry (#{$inquiry->id})",
            "From: {$inquiry->name} ({$inquiry->email})",
        ];
        if (filled($inquiry->company)) {
            $lines[] = "Company: {$inquiry->company}";
        }
        if (filled($inquiry->hiring_role)) {
            $lines[] = 'Role: '.$inquiry->hiringRoleLabel();
        }
        if (filled($inquiry->engagement_model)) {
            $lines[] = 'Engagement: '.$inquiry->engagementModelLabel();
        }
        $lines[] = "Subject: {$inquiry->subject}";
        $lines[] = '';
        $lines[] = mb_strimwidth(trim($inquiry->message), 0, 320, '…');
        $lines[] = '';
        $lines[] = 'Review in CRM: '.url('/admin/inquiries');

        return $this->sendMessage($chatId, implode("\n", $lines));
    }

    /**
     * Build inline keyboard controls for a handoff conversation (includes native
     * Telegram Mini App `web_app` button automatically when served over HTTPS).
     *
     * @return array{inline_keyboard: list<list<array<string, mixed>>>}
     */
    public function buildConversationInlineKeyboard(AiConversation $conversation): array
    {
        $ref = $conversation->shortRef();
        $rows = [
            [
                ['text' => '💬 Reply Here', 'callback_data' => "tg:focus:{$ref}"],
                ['text' => '📋 Brief', 'callback_data' => "tg:brief:{$ref}"],
            ],
            [
                ['text' => '✅ Resolve', 'callback_data' => "tg:resolve:{$ref}"],
                ['text' => '🤖 Resume AI', 'callback_data' => "tg:resume_ai:{$ref}"],
            ],
        ];

        $miniAppUrl = $this->automation->telegramMiniAppUrl();
        if (str_starts_with(strtolower($miniAppUrl), 'https://')) {
            $rows[] = [
                [
                    'text' => '📱 Open Admin Mini App',
                    'web_app' => ['url' => "{$miniAppUrl}?conv={$conversation->public_id}"],
                ],
            ];
        }

        return ['inline_keyboard' => $rows];
    }

    /**
     * @param  array<string, mixed>|null  $replyMarkup
     * @return array{ok: bool, message_id: int|null, error: string|null}
     */
    public function sendMessage(
        string $chatId,
        string $text,
        ?int $replyToMessageId = null,
        ?array $replyMarkup = null,
        ?string $parseMode = null,
    ): array {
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
        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }
        if ($parseMode !== null && $parseMode !== '') {
            $payload['parse_mode'] = $parseMode;
        }

        try {
            $response = Http::timeout(12)
                ->acceptJson()
                ->post("https://api.telegram.org/bot{$token}/sendMessage", $payload);
        } catch (Throwable $e) {
            return ['ok' => false, 'message_id' => null, 'error' => $e->getMessage()];
        }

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

    public function answerCallbackQuery(string $callbackQueryId, string $text = '', bool $showAlert = false): bool
    {
        $token = $this->automation->telegramBotToken();
        if ($token === null || trim($callbackQueryId) === '') {
            return false;
        }

        try {
            $response = Http::timeout(8)
                ->acceptJson()
                ->post("https://api.telegram.org/bot{$token}/answerCallbackQuery", [
                    'callback_query_id' => $callbackQueryId,
                    'text' => mb_strimwidth($text, 0, 190, '…'),
                    'show_alert' => $showAlert,
                ]);

            return $response->successful() && (bool) $response->json('ok');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Pull pending inbound Admin replies & inline button callbacks via Telegram `getUpdates`.
     * Essential for localhost / non-HTTPS setups or webhook recovery without losing messages.
     *
     * @return array{ok: bool, processed: int, replies: int, callbacks: int, actions: list<string>, error: string|null}
     */
    public function syncUpdates(HandleTelegramWebhook $handler, int $limit = 25): array
    {
        $token = $this->automation->telegramBotToken();
        if ($token === null) {
            return ['ok' => false, 'processed' => 0, 'replies' => 0, 'callbacks' => 0, 'actions' => [], 'error' => 'Telegram bot token is not configured.'];
        }

        $offset = $this->automation->telegramLastUpdateId() + 1;
        $query = [
            'limit' => max(1, min(100, $limit)),
            'timeout' => 0,
            'allowed_updates' => json_encode(['message', 'callback_query']),
        ];
        if ($offset > 1) {
            $query['offset'] = $offset;
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->get("https://api.telegram.org/bot{$token}/getUpdates", $query);
        } catch (Throwable $e) {
            return ['ok' => false, 'processed' => 0, 'replies' => 0, 'callbacks' => 0, 'actions' => [], 'error' => $e->getMessage()];
        }

        if (! $response->successful() || ! $response->json('ok')) {
            return [
                'ok' => false,
                'processed' => 0,
                'replies' => 0,
                'callbacks' => 0,
                'actions' => [],
                'error' => (string) ($response->json('description') ?? 'Telegram getUpdates failed (HTTP '.$response->status().')'),
            ];
        }

        $result = $response->json('result');
        if (! is_array($result) || ! array_is_list($result)) {
            return ['ok' => true, 'processed' => 0, 'replies' => 0, 'callbacks' => 0, 'actions' => [], 'error' => null];
        }

        $maxUpdateId = $this->automation->telegramLastUpdateId();
        $processed = 0;
        $replies = 0;
        $callbacks = 0;
        $actions = [];

        foreach ($result as $update) {
            if (! is_array($update)) {
                continue;
            }
            $updateId = isset($update['update_id']) && is_numeric($update['update_id']) ? (int) $update['update_id'] : 0;
            if ($updateId > $maxUpdateId) {
                $maxUpdateId = $updateId;
            }

            /** @var array<string, mixed> $typedUpdate */
            $typedUpdate = $update;
            $outcome = $handler->handle($typedUpdate);
            $action = $outcome['action'];
            $actions[] = $action;
            $processed++;

            if ($action === 'replied') {
                $replies++;
            } elseif (str_starts_with($action, 'callback_')) {
                $callbacks++;
            }
        }

        if ($maxUpdateId > $this->automation->telegramLastUpdateId()) {
            $this->automation->setTelegramLastUpdateId($maxUpdateId);
        }

        return [
            'ok' => true,
            'processed' => $processed,
            'replies' => $replies,
            'callbacks' => $callbacks,
            'actions' => $actions,
            'error' => null,
        ];
    }

    /**
     * Automatically pull inbound Telegram replies when running on local HTTP (where Telegram
     * webhooks cannot reach localhost). Protected by a 3-second atomic cooldown + lock.
     */
    public function syncUpdatesIfPollingMode(HandleTelegramWebhook $handler): void
    {
        if (app()->runningUnitTests() || ! $this->automation->isTelegramReady()) {
            return;
        }

        // Only auto-poll when running on non-HTTPS (localhost / LAN dev)
        if ($this->automation->telegramUsesHttps()) {
            return;
        }

        if (! Cache::add('telegram:auto_poll_cooldown', 1, 3)) {
            return;
        }

        $lock = Cache::lock('telegram:auto_poll_mutex', 10);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->syncUpdates($handler, 20);
        } catch (Throwable $e) {
            Log::debug('Telegram auto-poll sync skipped.', ['error' => $e->getMessage()]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Fetch live webhook status (`getWebhookInfo`) for Admin Diagnostics & Mini App Status tab.
     *
     * @return array{ok: bool, url: string, pending_update_count: int, last_error_message: string|null, transport_mode: string, allowed_updates: list<string>}
     */
    public function getWebhookInfo(): array
    {
        $token = $this->automation->telegramBotToken();
        $fallback = [
            'ok' => false,
            'url' => '',
            'pending_update_count' => 0,
            'last_error_message' => $token === null ? 'Bot token not configured.' : null,
            'transport_mode' => $this->automation->telegramTransportMode(),
            'allowed_updates' => [],
        ];

        if ($token === null) {
            return $fallback;
        }

        try {
            $response = Http::timeout(8)
                ->acceptJson()
                ->get("https://api.telegram.org/bot{$token}/getWebhookInfo");

            if (! $response->successful() || ! $response->json('ok')) {
                return $fallback;
            }

            $res = $response->json('result');
            if (! is_array($res)) {
                return $fallback;
            }

            $url = is_string($res['url'] ?? null) ? $res['url'] : '';
            $allowed = is_array($res['allowed_updates'] ?? null)
                ? array_values(array_filter(array_map(static fn (mixed $v): string => is_string($v) ? $v : '', $res['allowed_updates'])))
                : [];

            return [
                'ok' => true,
                'url' => $url,
                'pending_update_count' => is_numeric($res['pending_update_count'] ?? null) ? (int) $res['pending_update_count'] : 0,
                'last_error_message' => is_string($res['last_error_message'] ?? null) ? $res['last_error_message'] : null,
                'transport_mode' => $url !== '' ? 'webhook' : 'polling',
                'allowed_updates' => $allowed,
            ];
        } catch (Throwable $e) {
            $fallback['last_error_message'] = $e->getMessage();

            return $fallback;
        }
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
        if (! str_starts_with(strtolower($url), 'https://')) {
            // Clear any broken remote webhook so local `getUpdates` polling works reliably
            Http::timeout(10)->acceptJson()->post("https://api.telegram.org/bot{$token}/deleteWebhook", [
                'drop_pending_updates' => false,
            ]);

            return [
                'ok' => true,
                'description' => 'Local HTTP environment detected — enabled automatic Live Polling Sync (getUpdates) so your Telegram replies still deliver live without HTTPS.',
            ];
        }

        $secret = $this->automation->telegramWebhookSecret();

        $response = Http::timeout(12)
            ->acceptJson()
            ->post("https://api.telegram.org/bot{$token}/setWebhook", [
                'url' => $url,
                'secret_token' => $secret,
                'allowed_updates' => ['message', 'callback_query'],
                'drop_pending_updates' => false,
            ]);

        return [
            'ok' => $response->successful() && (bool) $response->json('ok'),
            'description' => (string) ($response->json('description') ?? 'HTTP '.$response->status()),
        ];
    }

    /**
     * Configure bot slash commands (`/status`, `/focus`, `/resolve`, `/ai`, `/brief`, `/help`)
     * and native Telegram Mini App menu button (`setChatMenuButton`) when HTTPS URL is given.
     *
     * @return array{ok: bool, commands_ok: bool, menu_button_ok: bool, description: string}
     */
    public function configureMiniAppAndCommands(?string $overrideHttpsUrl = null): array
    {
        $token = $this->automation->telegramBotToken();
        if ($token === null) {
            return [
                'ok' => false,
                'commands_ok' => false,
                'menu_button_ok' => false,
                'description' => 'Configure an encrypted Telegram Bot Token first.',
            ];
        }

        $cmdResp = Http::timeout(10)->acceptJson()->post("https://api.telegram.org/bot{$token}/setMyCommands", [
            'commands' => [
                ['command' => 'status', 'description' => 'List active client chats & switch target'],
                ['command' => 'focus', 'description' => 'Switch direct chat target: /focus CONV-XXXXXX'],
                ['command' => 'resolve', 'description' => 'Mark the active conversation resolved'],
                ['command' => 'ai', 'description' => 'Hand the active thread back to AI Brain'],
                ['command' => 'brief', 'description' => 'View full scope, estimate & docs'],
                ['command' => 'help', 'description' => 'Show quick guide (no /reply needed)'],
            ],
        ]);
        $commandsOk = $cmdResp->successful() && (bool) $cmdResp->json('ok');

        $targetUrl = trim((string) ($overrideHttpsUrl ?: $this->automation->telegramMiniAppUrl()));
        $menuButtonOk = false;
        $menuMsg = '';

        if (str_starts_with(strtolower($targetUrl), 'https://')) {
            $payload = [
                'menu_button' => [
                    'type' => 'web_app',
                    'text' => 'Admin Hub',
                    'web_app' => ['url' => $targetUrl],
                ],
            ];
            $adminChatId = $this->automation->telegramAdminChatId();
            if ($adminChatId !== null && is_numeric($adminChatId)) {
                $payload['chat_id'] = (int) $adminChatId;
            }

            $menuResp = Http::timeout(10)->acceptJson()->post("https://api.telegram.org/bot{$token}/setChatMenuButton", $payload);
            $menuButtonOk = $menuResp->successful() && (bool) $menuResp->json('ok');
            $menuMsg = $menuButtonOk
                ? "Telegram Mini App menu button bound to {$targetUrl}."
                : 'Menu button error: '.(string) ($menuResp->json('description') ?? 'HTTP '.$menuResp->status());
        } else {
            $menuMsg = 'Slash commands registered! Provide an HTTPS Mini App URL (or deploy to HTTPS) to pin the Telegram Mini App button inside Telegram.';
        }

        return [
            'ok' => $commandsOk,
            'commands_ok' => $commandsOk,
            'menu_button_ok' => $menuButtonOk,
            'description' => trim(($commandsOk ? 'Bot commands synced. ' : 'Command sync failed. ').$menuMsg),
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
