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
        ->assertJsonPath('app.server_version', '4.5.0')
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

it('enforces full admin blog group, article publishing, comment moderation, CMS & RBAC workflows while isolating standard users', function (): void {
    $admin = User::factory()->create([
        'role' => AccountRole::Admin,
        'email' => 'admin.studio@devfolio.test',
    ]);
    $member = User::factory()->create([
        'role' => AccountRole::User,
        'email' => 'reader.member@devfolio.test',
    ]);

    $adminToken = $admin->createToken('Android Admin Studio')->plainTextToken;
    $memberToken = $member->createToken('Android Member App')->plainTextToken;

    // 1. Admin creates a new Blog Group (Category) & Tag
    $groupRes = $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])
        ->postJson('/api/v1/dashboard/categories', [
            'name' => 'Mobile Systems',
            'description' => 'Native Android & Laravel API architecture guides.',
        ])
        ->assertCreated()
        ->assertJsonPath('category.name', 'Mobile Systems');

    $groupId = (int) $groupRes->json('category.id');
    $groupSlug = (string) $groupRes->json('category.slug');

    $tagRes = $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])
        ->postJson('/api/v1/dashboard/tags', ['name' => 'kotlin-compose'])
        ->assertCreated();
    $tagId = (int) $tagRes->json('tag.id');

    // 2. Admin writes & publishes an Article inside the new Blog Group
    $postRes = $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])
        ->postJson('/api/v1/dashboard/posts', [
            'title' => 'Shipping Full RBAC Admin Workspaces on Android',
            'excerpt' => 'Permission-driven Kotlin Compose studios backed by Laravel 13.',
            'body' => '## Architecture Overview\n\nBuilding a full-access native mobile admin studio using Sanctum Bearer tokens and dynamic Laravel permission registries.',
            'category_id' => $groupId,
            'tag_ids' => [$tagId],
            'is_featured' => true,
            'status' => 'published',
        ])
        ->assertCreated()
        ->assertJsonPath('post.status', 'published')
        ->assertJsonPath('post.category.id', $groupId);

    $postSlug = (string) $postRes->json('post.slug');
    $postId = (int) $postRes->json('post.id');

    // 3. Public Blog endpoint exposes the new Blog Group facet and filters articles cleanly
    $this->getJson("/api/v1/posts?category={$groupSlug}")
        ->assertOk()
        ->assertJsonPath('data.0.slug', $postSlug)
        ->assertJsonFragment(['slug' => $groupSlug, 'name' => 'Mobile Systems']);

    // 4. Admin can access Portfolio CMS, AI Brain, RBAC Matrix, Diagnostics & Audit Logs
    $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])->getJson('/api/v1/admin/portfolio')->assertOk();
    $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])->getJson('/api/v1/admin/automation/brain')->assertOk();
    $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])->getJson('/api/v1/admin/rbac')->assertOk();
    $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])->getJson('/api/v1/admin/system/diagnostics')->assertOk();
    $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])->getJson('/api/v1/admin/audit-logs')->assertOk();

    // 5. Regular User can create own Draft, comment on published article, and manage API tokens — but is blocked (403) from Blog Group creation & Admin APIs
    Auth::forgetGuards();
    $this->withHeaders(['Authorization' => "Bearer {$memberToken}"])
        ->postJson('/api/v1/dashboard/categories', ['name' => 'Unauthorized Group'])
        ->assertForbidden();

    $this->withHeaders(['Authorization' => "Bearer {$memberToken}"])
        ->getJson('/api/v1/admin/portfolio')
        ->assertForbidden();

    $this->withHeaders(['Authorization' => "Bearer {$memberToken}"])
        ->postJson('/api/v1/dashboard/posts', [
            'title' => 'My Personal Learning Notes',
            'body' => 'Drafting notes from the mobile client with standard user permissions.',
            'status' => 'published', // Backend must safely downgrade to draft because User lacks post:publish
        ])
        ->assertCreated()
        ->assertJsonPath('post.status', 'draft');

    $commentRes = $this->withHeaders(['Authorization' => "Bearer {$memberToken}"])
        ->postJson("/api/v1/posts/{$postSlug}/comments", [
            'body' => 'Super clean RBAC architecture guide!',
        ])
        ->assertCreated()
        ->assertJsonPath('comment.status', 'pending');

    $commentId = (int) $commentRes->json('comment.id');

    $tokenRes = $this->withHeaders(['Authorization' => "Bearer {$memberToken}"])
        ->postJson('/api/v1/account/tokens', ['name' => 'Mobile CLI Test', 'expires_in_days' => 30])
        ->assertCreated();
    expect((string) $tokenRes->json('plain_text_token'))->not->toBeEmpty();

    // 6. Admin approves the member's comment and updates/archives the article cleanly
    Auth::forgetGuards();
    $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])
        ->postJson("/api/v1/dashboard/comments/{$commentId}/approve")
        ->assertOk()
        ->assertJsonPath('comment.status', 'approved');

    $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])
        ->postJson("/api/v1/dashboard/posts/{$postId}/unpublish")
        ->assertOk()
        ->assertJsonPath('post.status', 'draft');
});
