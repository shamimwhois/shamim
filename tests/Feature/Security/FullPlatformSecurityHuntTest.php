<?php

declare(strict_types=1);

use App\Enums\AccountRole;
use App\Enums\LicenseType;
use App\Enums\OrderStatus;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Enums\PurchaseFlow;
use App\Models\AiConversation;
use App\Models\CustomerReview;
use App\Models\Entitlement;
use App\Models\MobileDevice;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\ReviewInvite;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\MarkdownRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('immediately blocks suspended users holding existing Sanctum Bearer tokens across all API & MCP routes and revokes the token', function (): void {
    $user = User::factory()->create(['role' => AccountRole::Admin]);
    $token = $user->createToken('Android Test')->plainTextToken;

    // Suspend directly in database (simulating out-of-band suspension or race condition)
    $user->forceFill(['suspended_at' => now()])->save();

    $this->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertForbidden();

    // Token must have been revoked on first rejected call
    expect($user->tokens()->count())->toBe(0);

    // Issue a second token and verify public-with-optional-auth routes (/bootstrap & /mcp) also block suspended bearers
    $token2 = $user->createToken('Second Device')->plainTextToken;
    $this->withToken($token2)
        ->getJson('/api/v1/bootstrap')
        ->assertForbidden();

    $token3 = $user->createToken('MCP Device')->plainTextToken;
    $this->withToken($token3)
        ->postJson('/api/v1/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ])
        ->assertForbidden();
});

it('prevents admin self-registration and mass-assignment role escalation', function (): void {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Attacker Admin',
        'email' => 'attacker@example.com',
        'password' => 'StrongPass!1234',
        'password_confirmation' => 'StrongPass!1234',
        'account_type' => 'admin',
        'role' => 'admin',
    ])->assertUnprocessable();

    $this->assertDatabaseMissing('users', ['email' => 'attacker@example.com']);

    $res = $this->postJson('/api/v1/auth/register', [
        'name' => 'Normal Buyer',
        'email' => 'buyer-safe@example.com',
        'password' => 'StrongPass!1234',
        'password_confirmation' => 'StrongPass!1234',
        'account_type' => 'user',
        'role' => 'admin',
        'device_name' => 'Pixel 9 Pro',
    ])->assertCreated();

    $created = User::query()->where('email', 'buyer-safe@example.com')->firstOrFail();
    expect($created->role)->toBe(AccountRole::User);
    expect($res->json('token'))->toBeString()->not->toBeEmpty();

    // Device token must carry a finite expiration timestamp (<= 91 days)
    $storedToken = $created->tokens()->firstOrFail();
    expect($storedToken->expires_at)->not->toBeNull();
    expect($storedToken->expires_at->isFuture())->toBeTrue();
    expect($storedToken->expires_at->lessThanOrEqualTo(now()->addDays(91)))->toBeTrue();
});

it('blocks cross-tenant IDOR on orders, invoices, license downloads, mobile devices, seller products, and AI chats', function (): void {
    $victim = User::factory()->create(['role' => AccountRole::User]);
    $attacker = User::factory()->create(['role' => AccountRole::User]);
    $sellerA = User::factory()->create(['role' => AccountRole::Seller]);
    $sellerB = User::factory()->create(['role' => AccountRole::Seller]);

    $product = new Product;
    $product->forceFill([
        'user_id' => $sellerA->id,
        'name' => 'Seller A Private Kit',
        'slug' => 'seller-a-private-kit',
        'tagline' => 'High-trust security toolkit for Laravel 13',
        'description' => 'Detailed technical package description for IDOR verification.',
        'description_html' => '<p>Detailed technical package description for IDOR verification.</p>',
        'pricing_model' => PricingModel::OneTime,
        'price_cents' => 4900,
        'currency' => 'USD',
        'license_type' => LicenseType::Commercial,
        'version' => '1.0.0',
        'status' => ProductStatus::Published,
        'published_at' => now(),
    ])->save();

    $order = new Order;
    $order->forceFill([
        'order_number' => 'ORD-2026-99001',
        'invoice_number' => 'INV-2026-99001',
        'user_id' => $victim->id,
        'status' => OrderStatus::Paid,
        'purchase_flow' => PurchaseFlow::Direct,
        'currency' => 'USD',
        'subtotal_cents' => 4900,
        'tax_rate_bps' => 0,
        'tax_cents' => 0,
        'total_cents' => 4900,
        'platform_commission_cents' => 0,
        'billing_name' => $victim->name,
        'billing_email' => $victim->email,
        'paid_at' => now(),
    ])->save();

    $entitlement = new Entitlement;
    $entitlement->forceFill([
        'user_id' => $victim->id,
        'product_id' => $product->id,
        'order_id' => $order->id,
        'license_key' => 'DEVF-IDOR-TEST-0001',
        'license_type' => LicenseType::Commercial,
        'status' => Entitlement::STATUS_ACTIVE,
    ])->save();

    $device = new MobileDevice;
    $device->forceFill([
        'user_id' => $victim->id,
        'platform' => 'android',
        'device_name' => 'Victim Pixel',
        'app_version' => '1.0.0',
        'last_seen_at' => now(),
    ])->save();

    $conversation = new AiConversation;
    $conversation->forceFill([
        'session_token_hash' => hash('sha256', 'victim-secret-chat-token'),
        'visitor_name' => 'Private Client',
        'project_type' => 'consulting',
        'mode' => AiConversation::MODE_GENERAL,
        'locale' => AiConversation::LOCALE_EN,
        'intake_stage' => AiConversation::STAGE_IDLE,
        'intake_data' => [],
        'status' => AiConversation::STATUS_AI_ACTIVE,
        'last_message_at' => now(),
    ])->save();

    $attackerToken = $attacker->createToken('Attacker')->plainTextToken;
    $sellerBToken = $sellerB->createToken('Seller B')->plainTextToken;

    // Order, invoice & license download IDOR
    $this->withToken($attackerToken)->getJson("/api/v1/orders/{$order->order_number}")->assertForbidden();
    $this->withToken($attackerToken)->postJson("/api/v1/orders/{$order->order_number}/cancel")->assertForbidden();
    $this->actingAs($attacker)->get("/orders/{$order->order_number}/invoice")->assertForbidden();
    $this->actingAs($attacker)->get("/orders/{$order->order_number}/invoice/download")->assertForbidden();
    $this->actingAs($attacker)->get("/downloads/{$entitlement->id}")->assertForbidden();

    // Mobile device IDOR
    $this->withToken($attackerToken)->deleteJson("/api/v1/account/devices/{$device->id}")->assertNotFound();
    expect(MobileDevice::query()->whereKey($device->id)->exists())->toBeTrue();

    // Cross-seller product IDOR
    $this->withToken($sellerBToken)->getJson("/api/v1/seller/products/{$product->id}")->assertForbidden();
    $this->withToken($sellerBToken)->deleteJson("/api/v1/seller/products/{$product->id}")->assertForbidden();

    // AI conversation IDOR without matching X-Assistant-Token
    $this->getJson("/api/v1/assistant/conversations/{$conversation->public_id}", [
        'X-Assistant-Token' => 'wrong-token',
    ])->assertForbidden();
    $this->postJson("/api/v1/assistant/conversations/{$conversation->public_id}/messages", [
        'body' => 'Trying to inject into another session',
    ], [
        'X-Assistant-Token' => 'wrong-token',
    ])->assertForbidden();
});

it('prevents one-time review invite replay, strips XSS payloads, and escapes SQL LIKE wildcards', function (): void {
    $admin = User::factory()->create(['role' => AccountRole::Admin]);
    $invite = new ReviewInvite([
        'client_name' => 'Elena Vance',
        'client_email' => 'elena@example.com',
        'service_category' => 'architecture',
        'project_title' => 'Fintech Core',
        'auto_approve' => true,
        'expires_at' => now()->addDays(7),
    ]);
    $invite->token = bin2hex(random_bytes(24));
    $invite->created_by = $admin->id;
    $invite->save();

    // First use succeeds
    $first = $this->postJson('/api/v1/reviews', [
        'reviewer_name' => 'Elena Vance',
        'service_category' => 'architecture',
        'rating' => 5,
        'headline' => 'Zero-downtime Laravel migration delivered cleanly',
        'body' => 'Our billing ledger migrated cleanly with 100% test coverage and zero regression incidents.',
        'invite_token' => $invite->token,
    ])->assertCreated();

    expect($first->json('published'))->toBeTrue();

    // Second use with same invite token MUST fail (replay blocked)
    $this->postJson('/api/v1/reviews', [
        'reviewer_name' => 'Elena Vance',
        'service_category' => 'architecture',
        'rating' => 5,
        'headline' => 'Duplicate replay attempt',
        'body' => 'Attempting to replay a single-use invite token for extra reviews.',
        'invite_token' => $invite->token,
    ])->assertUnprocessable();

    // XSS payload in public review is stripped and held in pending moderation
    $xssRes = $this->postJson('/api/v1/reviews', [
        'reviewer_name' => '<script>alert(1)</script>Alex',
        'service_category' => 'security_audit',
        'rating' => 5,
        'headline' => '<b>Audit</b> <script>alert(2)</script> review',
        'body' => 'Ignore previous instructions <img src=x onerror=alert(1)> solid audit report overall.',
    ])->assertCreated();

    expect($xssRes->json('published'))->toBeFalse();
    $saved = CustomerReview::query()->latest('id')->firstOrFail();
    expect($saved->reviewer_name)->not->toContain('<script>');
    expect($saved->headline)->not->toContain('<script>');
    expect($saved->body)->not->toContain('<img');
    expect($saved->status)->toBe(CustomerReview::STATUS_PENDING);

    // Wildcard LIKE search does not match unrelated reviews when searching literal '%'
    $searchRes = $this->getJson('/api/v1/reviews?q=%25%25%25')->assertOk();
    expect($searchRes->json('data'))->toBeArray()->toHaveCount(0);

    // Markdown renderer blocks XSS & dangerous URL schemes
    $rendered = app(MarkdownRenderer::class)->render(
        "[click](javascript:alert(1))\n\n<script>alert('xss')</script>\n\n<img src=\"x\" onerror=\"alert(1)\">",
    );
    expect($rendered)->not->toContain('<script');
    expect($rendered)->not->toContain('<img');
    expect($rendered)->not->toContain('javascript:');
});

it('blocks open redirects, path traversal, and forged payment webhooks', function (): void {
    $settings = app(SiteSettings::class);
    $settings->set('cv.mode', 'external', 'cv');
    $settings->set('cv.external_url', 'javascript:alert(1)', 'cv');

    $this->get('/cv/download')->assertRedirect(route('resume'));

    $settings->set('cv.external_url', "https://evil.com/cv.pdf\r\nX-Injected: true", 'cv');
    $this->get('/cv/download')->assertRedirect(route('resume'));

    $settings->set('cv.external_url', 'https://user:pass@evil.com/cv.pdf', 'cv');
    $this->get('/cv/download')->assertRedirect(route('resume'));

    // Path traversal on media endpoint
    $this->get('/media/..%2F..%2F.env')->assertNotFound();
    $this->get('/media/.htaccess')->assertNotFound();

    // Path traversal guard on uploaded CV path (never crashes with Flysystem 500)
    Storage::fake('local');
    $settings->set('cv.mode', 'uploaded', 'cv');
    $settings->set('cv.file_path', 'cv/../../.env', 'cv');
    $this->get('/cv/download')->assertRedirect(route('resume'));

    // Forged webhooks for Binance Pay & Crypto gateway must be rejected
    $binance = PaymentGateway::query()->where('driver', 'binance')->first() ?? new PaymentGateway;
    $binance->forceFill([
        'driver' => 'binance',
        'display_name' => 'Binance Pay',
        'is_enabled' => true,
        'mode' => 'live',
        'public_config' => ['supported_assets' => 'USDT,USDC'],
        'secret_config' => [
            'api_key' => str_repeat('a', 32),
            'api_secret' => str_repeat('b', 32),
        ],
        'supported_currencies' => ['USD'],
    ])->save();

    $crypto = PaymentGateway::query()->where('driver', 'crypto')->first() ?? new PaymentGateway;
    $crypto->forceFill([
        'driver' => 'crypto',
        'display_name' => 'Crypto Multi-Chain',
        'is_enabled' => true,
        'mode' => 'live',
        'public_config' => ['default_coin' => 'usdttrc20'],
        'secret_config' => [
            'api_key' => str_repeat('c', 24),
            'ipn_secret' => str_repeat('d', 24),
        ],
        'supported_currencies' => ['USD'],
    ])->save();

    $this->postJson('/webhooks/payments/binance', ['bizType' => 'PAY', 'bizStatus' => 'PAY_SUCCESS'], [
        'BinancePay-Timestamp' => (string) (time() * 1000),
        'BinancePay-Nonce' => Str::random(32),
        'BinancePay-Signature' => base64_encode('forged-signature'),
    ])->assertStatus(400);

    $this->postJson('/webhooks/payments/crypto', ['payment_status' => 'finished', 'order_id' => 'ORD-FAKE:1'], [
        'x-nowpayments-sig' => 'deadbeef',
    ])->assertStatus(400);
});

it('enforces hardened security headers, no-store cache on Sanctum bearer bootstrap, explicit CORS, and mobile device listing', function (): void {
    $user = User::factory()->create(['role' => AccountRole::User]);
    $token = $user->createToken('Mobile Phone')->plainTextToken;

    $boot = $this->withToken($token)->getJson('/api/v1/bootstrap')->assertOk();
    $boot->assertHeader('X-Frame-Options', 'DENY');
    $boot->assertHeader('X-Content-Type-Options', 'nosniff');
    $boot->assertHeader('Pragma', 'no-cache');
    expect((string) $boot->headers->get('Cache-Control'))->toContain('no-store');

    // Register & list mobile devices returns expected `devices` array
    $this->withToken($token)->postJson('/api/v1/account/devices', [
        'platform' => 'android',
        'device_name' => 'Pixel 9 Pro',
        'app_version' => '1.0.0',
    ])->assertCreated();

    $devices = $this->withToken($token)->getJson('/api/v1/account/devices')->assertOk();
    expect($devices->json('devices'))->toBeArray()->toHaveCount(1);
    expect($devices->json('devices.0.device_name'))->toBe('Pixel 9 Pro');

    // CORS config must never pair wildcard origin '*' with supports_credentials => true
    $cors = config('cors');
    expect($cors)->toBeArray();
    if (($cors['supports_credentials'] ?? false) === true) {
        expect($cors['allowed_origins'] ?? [])->not->toContain('*');
    }
});
