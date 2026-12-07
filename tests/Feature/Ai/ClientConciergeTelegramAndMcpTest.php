<?php

use App\Ai\Agents\ClientConciergeAgent;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ContactInquiry;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Services\AutomationSettings;
use App\Services\SiteSettings;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('Automation zero-simulation guard refuses enabling AI or Telegram without real credentials', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->putJson('/api/v1/admin/automation/config', [
            'ai_enabled' => true,
            'ai_provider' => 'gemini',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ai_enabled']);

    $this->actingAs($admin)
        ->putJson('/api/v1/admin/automation/config', [
            'telegram_enabled' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['telegram_enabled']);
});

test('Client Concierge handles session auth, Laravel AI SDK structured response, explicit Telegram handoff, and two-way webhook replies', function (): void {
    $this->seed(PortfolioSeeder::class);
    $admin = User::factory()->admin()->create();

    // Configure real-shaped AI + Telegram credentials encrypted at rest
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/automation/config', [
            'ai_provider' => 'gemini',
            'ai_api_key' => 'AIzaSyTestFakeKeyForUnitTestOnly12345',
            'ai_enabled' => true,
            'telegram_bot_token' => '123456789:AAHTestTelegramBotTokenForUnitTest',
            'telegram_admin_chat_id' => '99887766',
            'telegram_bot_username' => 'shamim_concierge_bot',
            'telegram_enabled' => true,
            'mcp_public_enabled' => true,
        ])
        ->assertOk()
        ->assertJsonPath('config.ai_ready', true)
        ->assertJsonPath('config.telegram_ready', true);

    // 1. Visitor starts a conversation
    $created = $this->postJson('/api/v1/assistant/conversations', [
        'project_type' => 'consulting',
    ])->assertCreated();

    $publicId = (string) $created->json('conversation.public_id');
    $token = (string) $created->json('session_token');

    // Wrong or missing session token is blocked (403)
    $this->getJson("/api/v1/assistant/conversations/{$publicId}")
        ->assertForbidden();

    // 2. Fake Laravel AI SDK response suggesting Telegram handoff
    ClientConciergeAgent::fake([
        [
            'reply' => 'Shamim brings 15+ years of Laravel architecture leadership. Would you like me to connect you directly to him on Telegram?',
            'needs_human_handoff' => true,
            'handoff_reason' => 'Custom SaaS architecture scoping requested.',
            'suggested_actions' => ['Approve Telegram handoff', 'Share budget'],
        ],
    ]);

    $turn = $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/messages", [
            'body' => 'Can Shamim build a custom multi-tenant Laravel platform for us?',
        ])
        ->assertCreated();

    $turn->assertJsonPath('conversation.status', AiConversation::STATUS_AWAITING_PERMISSION);
    $turn->assertJsonPath('reply_message.suggests_human_handoff', true);

    // 3. Explicit consent is strictly required before Telegram handoff
    $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/handoff", [
            'consent' => false,
            'visitor_name' => 'Sarah Connor',
            'visitor_email' => 'sarah@example.com',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['consent']);

    // 4. Visitor approves explicit Telegram handoff
    Http::fake([
        'https://api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => ['message_id' => 7771],
        ], 200),
    ]);

    $handoff = $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/handoff", [
            'consent' => true,
            'visitor_name' => 'Sarah Connor',
            'visitor_email' => 'sarah@example.com',
            'visitor_company' => 'Cyberdyne Systems',
            'project_type' => 'consulting',
            'budget_range' => '$15k-$25k',
            'timeline' => '6 weeks',
            'reason' => 'Need direct human kickoff',
        ])
        ->assertOk();

    $handoff->assertJsonPath('telegram_delivered', true);
    $handoff->assertJsonPath('conversation.status', AiConversation::STATUS_HUMAN_HANDOFF);
    expect(ContactInquiry::query()->where('email', 'sarah@example.com')->exists())->toBeTrue();

    // 5. Inbound Telegram Webhook enforces secret token & admin_chat_id
    $this->postJson('/webhooks/telegram', ['update_id' => 101])->assertForbidden();

    $webhookSecret = app(AutomationSettings::class)->telegramWebhookSecret();

    // Unauthorized Telegram chat is ignored cleanly
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $webhookSecret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 102,
            'message' => [
                'message_id' => 501,
                'chat' => ['id' => 11111111],
                'text' => 'Spoofed reply',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'rejected_unauthorized_chat');

    // Authorized owner replies to the Telegram thread message -> appears live in visitor chat!
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $webhookSecret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 103,
            'message' => [
                'message_id' => 502,
                'chat' => ['id' => 99887766],
                'reply_to_message' => ['message_id' => 7771],
                'text' => 'Hi Sarah! Happy to scope this today at 3 PM UTC.',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'replied');

    // Duplicate update_id is idempotent
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $webhookSecret)
        ->postJson('/webhooks/telegram', [
            'update_id' => 103,
            'message' => [
                'message_id' => 502,
                'chat' => ['id' => 99887766],
                'reply_to_message' => ['message_id' => 7771],
                'text' => 'Hi Sarah! Happy to scope this today at 3 PM UTC.',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.action', 'duplicate_ignored');

    // Visitor incremental polling sees Shamim's Telegram reply
    $poll = $this->withHeader('X-Assistant-Token', $token)
        ->getJson("/api/v1/assistant/conversations/{$publicId}")
        ->assertOk();

    $adminMsgs = collect($poll->json('messages'))->where('sender_type', AiMessage::SENDER_ADMIN);
    expect($adminMsgs)->toHaveCount(1);
    expect($adminMsgs->first()['body'])->toContain('Hi Sarah! Happy to scope this today');

    // Admin web console reply also works
    $this->actingAs($admin)
        ->postJson("/api/v1/admin/automation/conversations/{$publicId}/reply", [
            'body' => 'Sending architecture agenda now.',
        ])
        ->assertCreated();

    expect(AiMessage::query()->where('sender_type', AiMessage::SENDER_ADMIN)->count())->toBe(2);
});

test('JSON-RPC 2.0 MCP Server exposes public tools and enforces RBAC on admin tools', function (): void {
    $this->seed(PortfolioSeeder::class);
    Post::factory()->published()->create(['title' => 'Scaling Laravel Queues in Production']);
    $seller = User::factory()->seller()->create();
    (new Product)->forceFill([
        'user_id' => $seller->id,
        'name' => 'Laravel Tenancy Starter Kit',
        'slug' => 'laravel-tenancy-starter-kit',
        'tagline' => 'Production multi-tenant SaaS starter kit.',
        'description' => 'Complete multi-tenant starter kit for Laravel 13.',
        'description_html' => '<p>Complete multi-tenant starter kit for Laravel 13.</p>',
        'pricing_model' => 'one_time',
        'price_cents' => 4900,
        'currency' => 'USD',
        'license_type' => 'commercial',
        'version' => '1.0.0',
        'status' => 'published',
        'published_at' => now(),
    ])->save();

    // initialize
    $this->postJson('/api/v1/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
    ])
        ->assertOk()
        ->assertJsonPath('result.protocolVersion', '2025-03-26')
        ->assertJsonPath('result.serverInfo.name', 'devfolio-mcp');

    // Guest sees only public tools (no orders_summary or list_inquiries)
    $guestTools = $this->postJson('/api/v1/mcp', [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/list',
    ])->assertOk()->json('result.tools');

    $guestToolNames = collect($guestTools)->pluck('name')->all();
    expect($guestToolNames)->toContain('portfolio_profile', 'search_packages', 'search_articles', 'submit_project_inquiry');
    expect($guestToolNames)->not->toContain('orders_summary', 'list_inquiries');

    // Guest calling admin tool fails closed
    $this->postJson('/api/v1/mcp', [
        'jsonrpc' => '2.0',
        'id' => 3,
        'method' => 'tools/call',
        'params' => ['name' => 'orders_summary', 'arguments' => []],
    ])
        ->assertOk()
        ->assertJsonPath('error.code', -32602);

    // Guest calling public search_articles succeeds
    $articlesCall = $this->postJson('/api/v1/mcp', [
        'jsonrpc' => '2.0',
        'id' => 4,
        'method' => 'tools/call',
        'params' => ['name' => 'search_articles', 'arguments' => ['query' => 'Queues']],
    ])->assertOk();

    expect($articlesCall->json('result.content.0.text'))->toContain('Scaling Laravel Queues');

    // Authenticated Admin sees and executes orders_summary
    $admin = User::factory()->admin()->create();
    $bearer = $admin->createToken('mcp-test')->plainTextToken;

    $adminCall = $this->withToken($bearer)
        ->postJson('/api/v1/mcp', [
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => ['name' => 'orders_summary', 'arguments' => []],
        ])
        ->assertOk();

    expect($adminCall->json('result.content.0.text'))->toContain('total_orders');

    // Disabling public MCP keeps authenticated Bearer access working while blocking unauthenticated requests (403)
    app(SiteSettings::class)->set('automation.mcp.public_enabled', '0', 'automation', $admin->id);

    $this->withToken($bearer)
        ->postJson('/api/v1/mcp', [
            'jsonrpc' => '2.0',
            'id' => 6,
            'method' => 'ping',
        ])
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $this->withoutToken()
        ->postJson('/api/v1/mcp', [
            'jsonrpc' => '2.0',
            'id' => 7,
            'method' => 'ping',
        ])
        ->assertForbidden();
});
