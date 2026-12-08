<?php

declare(strict_types=1);

use App\Enums\AccountRole;
use App\Models\MobileDevice;
use App\Models\User;
use Database\Seeders\CommerceSeeder;
use Database\Seeders\CustomerReviewSeeder;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Support\Facades\Auth;

beforeEach(function (): void {
    $this->seed([
        PortfolioSeeder::class,
        CommerceSeeder::class,
        CustomerReviewSeeder::class,
    ]);
});

it('serves native mobile app bootstrap config without requiring authentication', function (): void {
    $this->getJson('/api/v1/mobile/config')
        ->assertOk()
        ->assertJsonPath('app.api_version', 'v1')
        ->assertJsonPath('app.server_version', '4.4.0')
        ->assertJsonPath('app.site_url', 'https://www.shamimstack.com')
        ->assertJsonPath('app.api_base_url', 'https://www.shamimstack.com/api/v1')
        ->assertJsonPath('app.privacy_policy_url', 'https://www.shamimstack.com/privacy')
        ->assertJsonPath('endpoints.health', 'https://www.shamimstack.com/api/v1/health')
        ->assertJsonPath('endpoints.notifications', 'https://www.shamimstack.com/api/v1/notifications')
        ->assertJsonPath('features.reviews_count', 6)
        ->assertJsonStructure([
            'app' => ['name', 'brand_mark', 'site_url', 'api_base_url', 'api_version', 'server_version', 'min_supported_version', 'latest_version', 'privacy_policy_url', 'assetlinks_url', 'signing_cert_sha256', 'currency'],
            'endpoints' => ['health', 'auth_login', 'portfolio', 'assistant', 'notifications', 'mobile_release', 'telegram_webhook', 'mcp'],
            'theme' => ['preset', 'radius', 'layout_preset'],
            'features' => ['ai_ready', 'telegram_ready', 'enabled_gateways_count', 'enabled_gateway_drivers', 'reviews_average', 'reviews_count'],
        ]);

    $this->get('/privacy')->assertOk();

    $this->getJson('/.well-known/assetlinks.json')
        ->assertOk()
        ->assertJsonPath('0.target.package_name', 'com.shamimstack.devfolio')
        ->assertJsonPath('0.target.namespace', 'android_app');
});

it('completes full native mobile Sanctum Bearer auth, device registration, IDOR protection, and admin workspace flow', function (): void {
    $admin = User::factory()->create([
        'role' => AccountRole::Admin,
        'email' => 'mobile-admin@devfolio.test',
        'password' => 'StrongPass#2026!',
    ]);
    $otherUser = User::factory()->create(['role' => AccountRole::User]);

    // 1. Mobile login with device_name issues a real Sanctum Bearer token
    $loginRes = $this->postJson('/api/v1/auth/login', [
        'email' => 'mobile-admin@devfolio.test',
        'password' => 'StrongPass#2026!',
        'device_name' => 'Android Pixel 9',
    ])->assertOk();

    $token = (string) $loginRes->json('token');
    expect($token)->not->toBeEmpty()
        ->and($loginRes->json('user.role'))->toBe('admin');

    $headers = ['Authorization' => "Bearer {$token}"];

    // 2. Register mobile device with encrypted push token (never leaked in response)
    $regRes = $this->withHeaders($headers)
        ->postJson('/api/v1/account/devices', [
            'platform' => 'android',
            'device_name' => 'Pixel 9 Pro (API 36)',
            'app_version' => '1.0.0',
            'push_token' => 'fcm_live_device_token_secret_99887766',
        ])
        ->assertCreated()
        ->assertJsonPath('device.platform', 'android')
        ->assertJsonPath('device.has_push_token', true)
        ->assertJsonMissingPath('device.push_token');

    $deviceId = (int) $regRes->json('device.id');
    expect(MobileDevice::query()->findOrFail($deviceId)->push_token)->toBe('fcm_live_device_token_secret_99887766');

    // 3. Cross-user IDOR delete attempt returns 404
    Auth::forgetGuards();
    $this->actingAs($otherUser, 'sanctum')
        ->deleteJson("/api/v1/account/devices/{$deviceId}")
        ->assertNotFound();

    // 4. Bearer token restores user session on public /bootstrap, marks owned products, and accesses admin workspace
    Auth::forgetGuards();
    $this->withHeaders($headers)
        ->getJson('/api/v1/bootstrap')
        ->assertOk()
        ->assertJsonPath('user.email', 'mobile-admin@devfolio.test')
        ->assertJsonPath('user.role', 'admin');
    $this->withHeaders($headers)->getJson('/api/v1/workspace/overview')->assertOk();
    $this->withHeaders($headers)->getJson('/api/v1/admin/reviews')->assertOk()->assertJsonPath('summary.total_reviews', 6);
    $this->withHeaders($headers)->getJson('/api/v1/admin/payments')->assertOk()->assertJsonCount(7, 'gateways');

    // 5. Owner unregisters device cleanly
    $this->withHeaders($headers)->deleteJson("/api/v1/account/devices/{$deviceId}")->assertOk();
    expect(MobileDevice::query()->find($deviceId))->toBeNull();
});

it('supports Customer/Client and Seller mobile registration while blocking admin privilege escalation', function (): void {
    // Attempted admin self-registration must be strictly rejected
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Sneaky Admin',
        'email' => 'sneaky@devfolio.test',
        'password' => 'StrongPass#2026!',
        'password_confirmation' => 'StrongPass#2026!',
        'account_type' => 'admin',
        'device_name' => 'Android Test',
    ])->assertUnprocessable()->assertJsonValidationErrors(['account_type']);

    // Customer / Client registration (role = user)
    $clientRes = $this->postJson('/api/v1/auth/register', [
        'name' => 'Amina Client',
        'email' => 'amina.client@devfolio.test',
        'password' => 'StrongPass#2026!',
        'password_confirmation' => 'StrongPass#2026!',
        'account_type' => 'user',
        'device_name' => 'Android Client Phone',
    ])->assertCreated();

    $clientToken = (string) $clientRes->json('token');
    expect($clientRes->json('user.role'))->toBe('user');
    Auth::forgetGuards();
    // Client can view workspace overview & orders, but cannot access Seller Studio or Admin APIs
    $this->withHeaders(['Authorization' => "Bearer {$clientToken}"])->getJson('/api/v1/workspace/overview')->assertOk();
    $this->withHeaders(['Authorization' => "Bearer {$clientToken}"])->getJson('/api/v1/seller/overview')->assertForbidden();
    $this->withHeaders(['Authorization' => "Bearer {$clientToken}"])->getJson('/api/v1/admin/users')->assertForbidden();

    // Seller registration (role = seller)
    Auth::forgetGuards();
    $sellerRes = $this->postJson('/api/v1/auth/register', [
        'name' => 'Rafiq Seller',
        'email' => 'rafiq.seller@devfolio.test',
        'password' => 'StrongPass#2026!',
        'password_confirmation' => 'StrongPass#2026!',
        'account_type' => 'seller',
        'device_name' => 'Android Seller Phone',
    ])->assertCreated();

    $sellerToken = (string) $sellerRes->json('token');
    expect($sellerRes->json('user.role'))->toBe('seller');
    Auth::forgetGuards();
    // Seller accesses Seller Studio overview & product creation, but is blocked from Admin APIs
    $this->withHeaders(['Authorization' => "Bearer {$sellerToken}"])->getJson('/api/v1/seller/overview')->assertOk();
    $this->withHeaders(['Authorization' => "Bearer {$sellerToken}"])->getJson('/api/v1/seller/products')->assertOk();
    $this->withHeaders(['Authorization' => "Bearer {$sellerToken}"])->getJson('/api/v1/admin/users')->assertForbidden();
});
