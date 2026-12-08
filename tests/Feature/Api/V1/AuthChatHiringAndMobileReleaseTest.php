<?php

declare(strict_types=1);

use App\Enums\HiringRole;
use App\Models\AiConversation;
use App\Models\ContactInquiry;
use App\Models\User;
use App\Services\MobileReleaseService;
use App\Services\SiteSettings;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function enableFakeTelegramForTest(): void
{
    $settings = app(SiteSettings::class);
    $settings->set('automation.telegram.enabled', '1', 'automation');
    $settings->set('automation.telegram.bot_token', '123456:TEST_BOT_TOKEN', 'automation', null, true);
    $settings->set('automation.telegram.admin_chat_id', '999888777', 'automation');
}

test('guest visitor must submit pre-chat customer info while signed-in member skips onboarding and notifies Telegram', function (): void {
    $this->seed(PortfolioSeeder::class);
    enableFakeTelegramForTest();

    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 101]], 200),
    ]);

    // 1. Guest visitor requiring pre-chat info is rejected without name/email
    $this->postJson('/api/v1/assistant/conversations', [
        'locale' => AiConversation::LOCALE_BN,
        'require_customer_info' => true,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['visitor_name', 'visitor_email']);

    // 2. Signed-in user skips pre-chat info completely (even if require_customer_info=true)
    $member = User::factory()->create([
        'name' => 'Rafiul Islam',
        'email' => 'rafiul@clientstudio.io',
        'role' => 'user',
    ]);
    Sanctum::actingAs($member);

    $created = $this->postJson('/api/v1/assistant/conversations', [
        'locale' => AiConversation::LOCALE_BN,
        'require_customer_info' => true,
    ])->assertCreated();

    $created->assertJsonPath('conversation.is_authenticated_member', true)
        ->assertJsonPath('conversation.user_id', $member->id)
        ->assertJsonPath('conversation.visitor_name', 'Rafiul Islam')
        ->assertJsonPath('conversation.visitor_email', 'rafiul@clientstudio.io')
        ->assertJsonPath('conversation.customer_info_completed', true)
        ->assertJsonPath('conversation.visitor_is_online', true);

    Http::assertSent(static function (HttpClientRequest $req): bool {
        if (! str_contains($req->url(), 'api.telegram.org/bot123456:TEST_BOT_TOKEN/sendMessage')) {
            return false;
        }
        $text = (string) ($req['text'] ?? '');

        return str_contains($text, 'Rafiul Islam')
            && str_contains($text, 'rafiul@clientstudio.io')
            && str_contains($text, 'Started Chat');
    });

    $publicId = (string) $created->json('conversation.public_id');
    $token = (string) $created->json('session_token');

    // 3. Invalid assistant token is rejected on presence endpoint (IDOR/auth guard)
    $this->withHeader('X-Assistant-Token', 'invalid-token')
        ->postJson("/api/v1/assistant/conversations/{$publicId}/presence", ['state' => 'left'])
        ->assertForbidden();

    // 4. Member sends a message, then leaves after 3 minutes -> updates DB & alerts Telegram
    $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/messages", [
            'body' => 'Hello, I want to check available packages.',
        ])
        ->assertCreated();

    $this->travel(3)->minutes();

    $left = $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/presence", ['state' => 'left'])
        ->assertOk();

    $left->assertJsonPath('visitor_is_online', false)
        ->assertJsonPath('telegram_notified', true)
        ->assertJsonPath('conversation.visitor_is_online', false);

    Http::assertSent(static function (HttpClientRequest $req): bool {
        $text = (string) ($req['text'] ?? '');

        return str_contains($text, 'Left Chat') && str_contains($text, 'Rafiul Islam');
    });

    // 5. Immediate repeat "left" ping is debounced (no duplicate Telegram spam)
    $leftRepeat = $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/presence", ['state' => 'left'])
        ->assertOk();
    $leftRepeat->assertJsonPath('telegram_notified', false);

    // 6. Admin live inbox exposes verified member & presence status
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->getJson('/api/v1/admin/automation/conversations')
        ->assertOk()
        ->assertJsonPath('data.0.is_authenticated_member', true)
        ->assertJsonPath('data.0.user_id', $member->id)
        ->assertJsonPath('data.0.visitor_is_online', false);
});

test('portfolio exposes all 6 hiring roles and inquiry API persists role, engagement model, and notifies Telegram', function (): void {
    $this->seed(PortfolioSeeder::class);
    enableFakeTelegramForTest();

    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 202]], 200),
    ]);

    $portfolio = $this->getJson('/api/v1/portfolio')->assertOk();
    $roles = collect($portfolio->json('hiring_roles'))->pluck('value')->all();

    expect($roles)->toBe([
        'junior_developer',
        'mid_level_developer',
        'senior_developer',
        'backend_developer',
        'frontend_developer',
        'system_design',
    ]);
    expect(collect($portfolio->json('engagement_models'))->pluck('value')->all())->toBe([
        'full_time',
        'part_time',
        'contract',
        'advisory',
    ]);

    // Invalid role fails validation cleanly
    $this->postJson('/api/v1/inquiries', [
        'name' => 'Recruiter One',
        'email' => 'hr@company.com',
        'type' => 'hiring',
        'hiring_role' => 'invalid_role',
        'subject' => 'Hiring test',
        'message' => 'Checking role enum validation on inquiries.',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['hiring_role']);

    // Valid role & engagement model saves and notifies Telegram
    $this->postJson('/api/v1/inquiries', [
        'name' => 'Farhana Akter',
        'email' => 'farhana@techbd.io',
        'company' => 'TechBD',
        'type' => 'hiring',
        'hiring_role' => HiringRole::SystemDesign->value,
        'engagement_model' => 'contract',
        'subject' => 'Hiring Inquiry — System Design & Architecture',
        'message' => 'We need you to design our multi-tenant Laravel billing platform.',
    ])->assertCreated();

    $saved = ContactInquiry::query()->where('email', 'farhana@techbd.io')->first();
    expect($saved)->not->toBeNull();
    expect($saved?->hiring_role)->toBe(HiringRole::SystemDesign->value);
    expect($saved?->engagement_model)->toBe('contract');
    expect($saved?->hiringRoleLabel())->toBe('System Design & Architecture');

    Http::assertSent(static function (HttpClientRequest $req): bool {
        $text = (string) ($req['text'] ?? '');

        return str_contains($text, 'New')
            && str_contains($text, 'Inquiry')
            && str_contains($text, 'System Design & Architecture')
            && str_contains($text, 'Contract / Freelance');
    });

    // Admin inquiry list surfaces role & engagement labels
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->getJson('/api/v1/admin/inquiries')
        ->assertOk()
        ->assertJsonPath('data.0.hiring_role', 'system_design')
        ->assertJsonPath('data.0.hiring_role_label', 'System Design & Architecture')
        ->assertJsonPath('data.0.engagement_model', 'contract')
        ->assertJsonPath('data.0.engagement_model_label', 'Contract / Freelance');
});

test('AI Brain detects multi-role hiring inquiries in Bengali and English accurately', function (): void {
    $this->seed(PortfolioSeeder::class);

    $created = $this->postJson('/api/v1/assistant/conversations', [
        'locale' => AiConversation::LOCALE_BN,
    ])->assertCreated();

    $publicId = (string) $created->json('conversation.public_id');
    $token = (string) $created->json('session_token');

    // Specific role mention yields a tailored reply for that role
    $replySpecific = $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/messages", [
            'body' => 'আমি আপনাকে জুনিয়র ডেভেলপার রোলে হায়ার করতে চাই',
        ])
        ->assertCreated();

    expect((string) $replySpecific->json('reply_message.body'))->toContain('Junior Developer')
        ->and($replySpecific->json('conversation.visitor_name'))->toBeNull();

    // General hiring inquiry lists all 6 flexible engineering roles
    $createdGeneral = $this->postJson('/api/v1/assistant/conversations', [
        'locale' => AiConversation::LOCALE_BN,
    ])->assertCreated();

    $replyAll = $this->withHeader('X-Assistant-Token', (string) $createdGeneral->json('session_token'))
        ->postJson('/api/v1/assistant/conversations/'.(string) $createdGeneral->json('conversation.public_id').'/messages', [
            'body' => 'আমি শামীমকে কোন কোন রোলে হায়ার করতে পারবো?',
        ])
        ->assertCreated();

    $body = (string) $replyAll->json('reply_message.body');
    expect($body)->toContain('Junior Developer')
        ->and($body)->toContain('Mid-Level Developer')
        ->and($body)->toContain('Senior Developer')
        ->and($body)->toContain('Backend Engineer')
        ->and($body)->toContain('Frontend Engineer')
        ->and($body)->toContain('System Design');
});

test('mobile release catalog syncs GitHub APK releases, protects against open redirects, and tracks website downloads', function (): void {
    Cache::flush();

    $fakeSha = str_repeat('a1b2c3d4', 8);

    Http::fake([
        'https://api.github.com/repos/shamimwhois/shamim/releases*' => Http::response([
            [
                'tag_name' => 'v4.1.0',
                'name' => 'Shamim Mobile v4.1.0',
                'draft' => false,
                'prerelease' => false,
                'published_at' => '2026-12-08T10:00:00Z',
                'html_url' => 'https://github.com/shamimwhois/shamim/releases/tag/v4.1.0',
                'body' => "Auth-aware chatbot + 6-role hiring.\nSHA-256: `{$fakeSha}`",
                'assets' => [
                    [
                        'name' => 'shamim-mobile-v4.1.0.apk',
                        'size' => 11534336,
                        'download_count' => 14,
                        'browser_download_url' => 'https://github.com/shamimwhois/shamim/releases/download/v4.1.0/shamim-mobile-v4.1.0.apk',
                    ],
                ],
            ],
        ], 200),
    ]);

    $catalog = $this->getJson('/api/v1/mobile/release')->assertOk();
    $catalog->assertJsonPath('latest.tag', 'v4.1.0')
        ->assertJsonPath('latest.version', '4.1.0')
        ->assertJsonPath('latest.apk_name', 'shamim-mobile-v4.1.0.apk')
        ->assertJsonPath('latest.sha256', $fakeSha)
        ->assertJsonPath('latest.has_apk', true)
        ->assertJsonPath('latest.github_download_count', 14);

    // Direct website download route redirects safely to official GitHub APK and increments counter
    $redirect = $this->get('/download/android')->assertRedirect(
        'https://github.com/shamimwhois/shamim/releases/download/v4.1.0/shamim-mobile-v4.1.0.apk',
    );
    expect($redirect->getStatusCode())->toBe(302);
    expect(app(MobileReleaseService::class)->catalog()['site_download_count'])->toBe(1);

    // Public SPA /download page renders HTTP 200
    $this->get('/download')->assertOk();

    // Open-redirect guard blocks forged non-GitHub asset URLs
    Cache::flush();
    Http::fake([
        'https://api.github.com/repos/shamimwhois/shamim/releases*' => Http::response([
            [
                'tag_name' => 'v4.1.1',
                'name' => 'Tampered Asset Test',
                'draft' => false,
                'prerelease' => false,
                'html_url' => 'https://evil.example.com/phish',
                'body' => 'Test',
                'assets' => [
                    [
                        'name' => 'evil.apk',
                        'size' => 1024,
                        'browser_download_url' => 'https://evil.example.com/evil.apk',
                    ],
                ],
            ],
        ], 200),
    ]);

    $safeUrl = app(MobileReleaseService::class)->resolveVerifiedDownloadTarget();
    expect($safeUrl)->toStartWith('https://github.com/shamimwhois/shamim/releases');
    expect($safeUrl)->not->toContain('evil.example.com');
});
