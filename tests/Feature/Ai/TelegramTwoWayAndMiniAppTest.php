<?php

declare(strict_types=1);

use App\Models\AiConversation;
use App\Models\AiKnowledgeEntry;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\AutomationSettings;
use App\Services\Telegram\TelegramMiniAppAuth;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function configureTelegramForTest(User $admin): string
{
    $botToken = '777111222:AAHUnitTestBotTokenForTwoWayMiniApp';
    test()->actingAs($admin)
        ->putJson('/api/v1/admin/automation/config', [
            'telegram_bot_token' => $botToken,
            'telegram_admin_chat_id' => '931774029',
            'telegram_bot_username' => 'gsmchat_bot',
            'telegram_enabled' => true,
        ])
        ->assertOk();

    return $botToken;
}

test('admin swipe-replying to ANY forwarded visitor follow-up message routes accurately across multiple open handoffs, auto-learns, and handles inline callbacks', function (): void {
    $this->seed(PortfolioSeeder::class);
    $admin = User::factory()->admin()->create();
    configureTelegramForTest($admin);

    // Open TWO concurrent live handoff conversations
    $convA = $this->postJson('/api/v1/assistant/conversations')->assertCreated();
    $convB = $this->postJson('/api/v1/assistant/conversations')->assertCreated();
    $publicIdA = (string) $convA->json('conversation.public_id');
    $tokenA = (string) $convA->json('session_token');
    $publicIdB = (string) $convB->json('conversation.public_id');
    $tokenB = (string) $convB->json('session_token');

    Http::fake([
        'https://api.telegram.org/*/sendMessage' => Http::sequence()
            ->push(['ok' => true, 'result' => ['message_id' => 1001]], 200) // Handoff alert A
            ->push(['ok' => true, 'result' => ['message_id' => 2001]], 200) // Handoff alert B
            ->push(['ok' => true, 'result' => ['message_id' => 1055]], 200) // Visitor follow-up A
            ->push(['ok' => true, 'result' => ['message_id' => 9999]], 200) // Confirmation receipts / callbacks
            ->whenEmpty(Http::response(['ok' => true, 'result' => ['message_id' => 9998]], 200)),
        'https://api.telegram.org/*/answerCallbackQuery' => Http::response(['ok' => true, 'result' => true], 200),
    ]);

    $this->withHeader('X-Assistant-Token', $tokenA)
        ->postJson("/api/v1/assistant/conversations/{$publicIdA}/handoff", [
            'consent' => true,
            'visitor_name' => 'Alice Dev',
            'visitor_email' => 'alice@example.com',
        ])->assertOk();

    $this->withHeader('X-Assistant-Token', $tokenB)
        ->postJson("/api/v1/assistant/conversations/{$publicIdB}/handoff", [
            'consent' => true,
            'visitor_name' => 'Bob Founder',
            'visitor_email' => 'bob@example.com',
        ])->assertOk();

    // Visitor A sends a follow-up message -> forwarded to Telegram as message_id 1055 AND persisted on ai_messages!
    $this->withHeader('X-Assistant-Token', $tokenA)
        ->postJson("/api/v1/assistant/conversations/{$publicIdA}/messages", [
            'body' => 'Do you support bKash and Nagad webhooks?',
        ])->assertCreated()->assertJsonPath('telegram_forwarded', true);

    expect(AiMessage::query()->where('telegram_message_id', 1055)->exists())->toBeTrue();

    // Admin swipe-replies directly to message 1055 (NOT initial thread alert 1001!) while 2 threads are open
    $secret = app(AutomationSettings::class)->telegramWebhookSecret();
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 3001,
            'message' => [
                'message_id' => 1056,
                'chat' => ['id' => 931774029],
                'reply_to_message' => ['message_id' => 1055, 'text' => '💬 Alice Dev: Do you support bKash?'],
                'text' => 'Yes Alice! We integrate official bKash OAuth2 and Nagad RSA-2048 webhooks with idempotency keys.',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'replied');

    // Verify Alice received the reply (NOT Bob!) AND AI Brain auto-learned it!
    $pollA = $this->withHeader('X-Assistant-Token', $tokenA)->getJson("/api/v1/assistant/conversations/{$publicIdA}")->assertOk();
    $pollB = $this->withHeader('X-Assistant-Token', $tokenB)->getJson("/api/v1/assistant/conversations/{$publicIdB}")->assertOk();

    expect(collect($pollA->json('messages'))->where('sender_type', AiMessage::SENDER_ADMIN)->count())->toBe(1);
    expect(collect($pollB->json('messages'))->where('sender_type', AiMessage::SENDER_ADMIN)->count())->toBe(0);
    expect(AiKnowledgeEntry::query()->where('source_type', AiKnowledgeEntry::SOURCE_ADMIN_REPLY)->where('status', AiKnowledgeEntry::STATUS_APPROVED)->count())->toBe(1);

    // Inline callback button `tg:resume_ai:CONV-...` returns Alice's conversation cleanly to AI Brain mode
    $shortRefA = (string) $pollA->json('conversation.short_ref');
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 3002,
            'callback_query' => [
                'id' => 'cbq-123',
                'from' => ['id' => 931774029],
                'message' => ['chat' => ['id' => 931774029], 'message_id' => 1055],
                'data' => "tg:resume_ai:{$shortRefA}",
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'callback_resumed_ai');

    expect(AiConversation::query()->where('public_id', $publicIdA)->value('status'))->toBe(AiConversation::STATUS_AI_ACTIVE);
});

test('localhost Telegram getUpdates polling sync pulls pending admin replies without HTTPS webhooks', function (): void {
    $this->seed(PortfolioSeeder::class);
    $admin = User::factory()->admin()->create();
    configureTelegramForTest($admin);

    $conv = $this->postJson('/api/v1/assistant/conversations')->assertCreated();
    $publicId = (string) $conv->json('conversation.public_id');
    $token = (string) $conv->json('session_token');
    $shortRef = (string) $conv->json('conversation.short_ref');

    AiConversation::query()->where('public_id', $publicId)->update([
        'status' => AiConversation::STATUS_HUMAN_HANDOFF,
        'telegram_chat_id' => '931774029',
        'telegram_thread_message_id' => 5550,
    ]);

    Http::fake([
        'https://api.telegram.org/*/getUpdates*' => Http::response([
            'ok' => true,
            'result' => [
                [
                    'update_id' => 88001,
                    'message' => [
                        'message_id' => 5551,
                        'chat' => ['id' => 931774029],
                        'reply_to_message' => ['message_id' => 5550],
                        'text' => "Pulled via localhost getUpdates for {$shortRef}!",
                    ],
                ],
            ],
        ], 200),
        'https://api.telegram.org/*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 5552]], 200),
    ]);

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/automation/telegram/sync')
        ->assertOk()
        ->assertJsonPath('processed', 1)
        ->assertJsonPath('replies', 1);

    $poll = $this->withHeader('X-Assistant-Token', $token)->getJson("/api/v1/assistant/conversations/{$publicId}")->assertOk();
    expect(collect($poll->json('messages'))->where('sender_type', AiMessage::SENDER_ADMIN)->first()['body'] ?? '')
        ->toContain('Pulled via localhost getUpdates');

    // Cursor persisted cleanly so future sync requests start from 88002
    expect(app(AutomationSettings::class)->telegramLastUpdateId())->toBe(88001);
});

test('Telegram Admin Mini App enforces HMAC-SHA256 initData auth, owner ID lock, replies, brain moderation, private doc downloads, and scoped CSP', function (): void {
    Storage::fake('local');
    $this->seed(PortfolioSeeder::class);

    $admin = User::factory()->admin()->create();
    $regularUser = User::factory()->create();
    $botToken = configureTelegramForTest($admin);

    // Create conversation with a private client document
    $conv = $this->postJson('/api/v1/assistant/conversations')->assertCreated();
    $publicId = (string) $conv->json('conversation.public_id');
    $token = (string) $conv->json('session_token');

    $specDoc = UploadedFile::fake()->createWithContent('tma-spec.txt', 'Need a Laravel SaaS dashboard with Stripe billing.');
    $uploaded = $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/attachments", ['file' => $specDoc])
        ->assertCreated();
    $attachmentPublicId = (string) $uploaded->json('attachment.public_id');

    // 1. Unauthenticated guest -> 401
    Auth::forgetGuards();
    $this->getJson('/api/v1/telegram-mini-app/bootstrap')->assertUnauthorized();

    // 2. Non-admin website user -> 403
    $this->actingAs($regularUser)->getJson('/api/v1/telegram-mini-app/bootstrap')->assertForbidden();

    // 3. Tampered HMAC initData -> 401
    $validInitData = TelegramMiniAppAuth::signInitData($botToken, ['id' => 931774029, 'first_name' => 'Shamim', 'username' => 'shamim']);
    $tamperedInitData = str_replace('Shamim', 'Hacker', $validInitData);
    $this->withHeader('X-Telegram-Init-Data', $tamperedInitData)
        ->getJson('/api/v1/telegram-mini-app/bootstrap')
        ->assertUnauthorized();

    // 4. Expired auth_date -> 401
    $expiredInitData = TelegramMiniAppAuth::signInitData($botToken, ['id' => 931774029, 'first_name' => 'Shamim'], time() - 7200);
    $this->withHeader('X-Telegram-Init-Data', $expiredInitData)
        ->getJson('/api/v1/telegram-mini-app/bootstrap')
        ->assertUnauthorized();

    // 5. Valid HMAC signature for a DIFFERENT Telegram user ID -> 403 Forbidden!
    $otherUserInitData = TelegramMiniAppAuth::signInitData($botToken, ['id' => 111222333, 'first_name' => 'Stranger']);
    $this->withHeader('X-Telegram-Init-Data', $otherUserInitData)
        ->getJson('/api/v1/telegram-mini-app/bootstrap')
        ->assertForbidden();

    // 6. Valid Admin HMAC initData works completely standalone (no cookies needed!)
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6601, 'url' => '', 'pending_update_count' => 0]], 200),
    ]);

    Auth::forgetGuards();

    $this->withHeader('X-Telegram-Init-Data', $validInitData)
        ->getJson('/api/v1/telegram-mini-app/bootstrap')
        ->assertOk()
        ->assertJsonPath('auth_mode', 'telegram_webapp')
        ->assertJsonPath('admin_name', 'Shamim');

    // Reply from Mini App -> delivers to visitor & syncs to Telegram
    $this->withHeader('X-Telegram-Init-Data', $validInitData)
        ->postJson("/api/v1/telegram-mini-app/conversations/{$publicId}/reply", [
            'body' => 'Hello from the Telegram Admin Mini App! Reviewing your SaaS spec now.',
        ])
        ->assertCreated()
        ->assertJsonPath('telegram_synced', true);

    // Download private client doc directly from Mini App with strict security headers
    $this->withHeader('X-Telegram-Init-Data', $validInitData)
        ->get("/api/v1/telegram-mini-app/attachments/{$attachmentPublicId}/download")
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', 'sandbox');

    // 7. Scoped CSP & Frame-Ancestors: /tg-admin allows Telegram iframe, while / keeps strict X-Frame-Options: DENY
    $tmaPage = $this->get('/tg-admin')->assertOk();
    expect($tmaPage->headers->get('X-Frame-Options'))->toBeNull();
    expect((string) $tmaPage->headers->get('Content-Security-Policy'))->toContain('https://web.telegram.org');

    $homePage = $this->get('/')->assertOk();
    $homePage->assertHeader('X-Frame-Options', 'DENY');
    expect((string) $homePage->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
});

test('admin can chat directly in Telegram without /reply or swipe-reply, switch visitors via inline focus button, and auto-join signed-in member chats', function (): void {
    $this->seed(PortfolioSeeder::class);
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create(['name' => 'Karim Rahman', 'email' => 'karim@shamimstack.com']);
    configureTelegramForTest($admin);
    $secret = app(AutomationSettings::class)->telegramWebhookSecret();

    Http::fake([
        'https://api.telegram.org/*/sendMessage' => Http::sequence()
            ->push(['ok' => true, 'result' => ['message_id' => 4101]], 200) // Handoff A
            ->push(['ok' => true, 'result' => ['message_id' => 4201]], 200) // Handoff B
            ->push(['ok' => true, 'result' => ['message_id' => 4901]], 200) // Receipts / notifications
            ->whenEmpty(Http::response(['ok' => true, 'result' => ['message_id' => 4999]], 200)),
        'https://api.telegram.org/*/answerCallbackQuery' => Http::response(['ok' => true, 'result' => true], 200),
    ]);

    // 1. Open TWO concurrent handoff conversations (A then B -> B becomes active direct-chat target!)
    $convA = $this->postJson('/api/v1/assistant/conversations')->assertCreated();
    $publicIdA = (string) $convA->json('conversation.public_id');
    $tokenA = (string) $convA->json('session_token');
    $shortRefA = (string) $convA->json('conversation.short_ref');

    $convB = $this->postJson('/api/v1/assistant/conversations')->assertCreated();
    $publicIdB = (string) $convB->json('conversation.public_id');
    $tokenB = (string) $convB->json('session_token');

    $this->withHeader('X-Assistant-Token', $tokenA)
        ->postJson("/api/v1/assistant/conversations/{$publicIdA}/handoff", [
            'consent' => true,
            'visitor_name' => 'Visitor Alpha',
            'visitor_email' => 'alpha@shamimstack.com',
        ])->assertOk();

    $this->withHeader('X-Assistant-Token', $tokenB)
        ->postJson("/api/v1/assistant/conversations/{$publicIdB}/handoff", [
            'consent' => true,
            'visitor_name' => 'Visitor Beta',
            'visitor_email' => 'beta@shamimstack.com',
        ])->assertOk();

    // 2. Admin types plain text directly (NO `/reply`, NO `reply_to_message`) -> auto-routes to latest active Visitor Beta!
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 7001,
            'message' => [
                'message_id' => 7101,
                'chat' => ['id' => 931774029],
                'text' => 'Hey Beta! Reviewing your architecture requirements right now.',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'replied');

    $pollA = $this->withHeader('X-Assistant-Token', $tokenA)->getJson("/api/v1/assistant/conversations/{$publicIdA}")->assertOk();
    $pollB = $this->withHeader('X-Assistant-Token', $tokenB)->getJson("/api/v1/assistant/conversations/{$publicIdB}")->assertOk();
    expect(collect($pollB->json('messages'))->where('sender_type', AiMessage::SENDER_ADMIN)->count())->toBe(1);
    expect(collect($pollA->json('messages'))->where('sender_type', AiMessage::SENDER_ADMIN)->count())->toBe(0);

    // 3. Unknown slash command is caught safely and NEVER delivered to visitors
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 7002,
            'message' => [
                'message_id' => 7102,
                'chat' => ['id' => 931774029],
                'text' => '/nonexistentcmd',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'unknown_command');

    // 4. Admin taps `💬 Reply Here` (`tg:focus:CONV-...`) on Visitor Alpha -> subsequent plain messages route to Alpha!
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 7003,
            'callback_query' => [
                'id' => 'cbq-focus-alpha',
                'from' => ['id' => 931774029],
                'message' => ['chat' => ['id' => 931774029], 'message_id' => 4101],
                'data' => "tg:focus:{$shortRefA}",
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'callback_focused');

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 7004,
            'message' => [
                'message_id' => 7104,
                'chat' => ['id' => 931774029],
                'text' => 'Hi Alpha! Switched right over to your thread without typing /reply.',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'replied');

    $pollAAfter = $this->withHeader('X-Assistant-Token', $tokenA)->getJson("/api/v1/assistant/conversations/{$publicIdA}")->assertOk();
    expect(collect($pollAAfter->json('messages'))->where('sender_type', AiMessage::SENDER_ADMIN)->first()['body'] ?? '')
        ->toContain('without typing /reply');

    // 5. Signed-in member opens chat (status = ai_active, Telegram auto-notified) -> Admin types directly & joins live!
    $memberConv = $this->actingAs($member)
        ->postJson('/api/v1/assistant/conversations', ['project_type' => 'consulting'])
        ->assertCreated();
    $memberPublicId = (string) $memberConv->json('conversation.public_id');
    $memberToken = (string) $memberConv->json('session_token');

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 7005,
            'message' => [
                'message_id' => 7105,
                'chat' => ['id' => 931774029],
                'text' => 'Welcome Karim! I am online live — how can I help today?',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'replied');

    $memberPoll = $this->withHeader('X-Assistant-Token', $memberToken)
        ->getJson("/api/v1/assistant/conversations/{$memberPublicId}")
        ->assertOk();
    expect($memberPoll->json('conversation.status'))->toBe(AiConversation::STATUS_HUMAN_HANDOFF);
    expect(collect($memberPoll->json('messages'))->where('sender_type', AiMessage::SENDER_ADMIN)->first()['body'] ?? '')
        ->toContain('Welcome Karim!');
});
