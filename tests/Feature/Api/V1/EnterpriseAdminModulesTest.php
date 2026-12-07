<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\PurchaseFlow;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeTestOrder(User $user, int $totalCents, OrderStatus $status = OrderStatus::Paid, string $currency = 'USD'): Order
{
    $order = new Order;
    $order->forceFill([
        'order_number' => 'DF-TEST-'.strtoupper(bin2hex(random_bytes(3))),
        'invoice_number' => 'INV-TEST-'.strtoupper(bin2hex(random_bytes(3))),
        'user_id' => $user->id,
        'status' => $status,
        'purchase_flow' => PurchaseFlow::Direct,
        'currency' => $currency,
        'subtotal_cents' => $totalCents,
        'tax_rate_bps' => 0,
        'tax_cents' => 0,
        'total_cents' => $totalCents,
        'platform_commission_cents' => 0,
        'billing_name' => $user->name,
        'billing_email' => $user->email,
        'paid_at' => $status === OrderStatus::Paid ? now() : null,
    ])->save();

    return $order;
}

it('returns 30-day analytics, order pipeline, multi-currency matrix, and fixed badge keys in workspace overview', function (): void {
    $admin = User::factory()->admin()->create();
    makeTestOrder($admin, 4900, OrderStatus::Paid, 'USD');

    $response = $this->actingAs($admin)->getJson('/api/v1/workspace/overview');

    $response->assertOk()
        ->assertJsonStructure([
            'badges' => ['pending_comments', 'pending_reviews', 'pending_review_products', 'pending_manual_orders', 'unread_inquiries', 'active_handoffs'],
            'platform' => [
                'analytics' => [
                    'daily_30d',
                    'order_pipeline' => ['pending', 'processing', 'paid', 'cancelled_or_refunded'],
                    'financial_by_currency',
                    'this_month' => ['revenue_cents', 'formatted_revenue', 'paid_orders', 'new_users', 'inquiries', 'published_posts'],
                    'posture_alerts',
                ],
            ],
        ])
        ->assertJsonPath('platform.analytics.order_pipeline.paid', 1);

    expect($response->json('platform.analytics.daily_30d'))->toHaveCount(30);
});

it('serves 12-month revenue analytics reports for authorized admins and blocks regular users', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    makeTestOrder($user, 12900, OrderStatus::Paid, 'USD');

    $this->actingAs($user)->getJson('/api/v1/admin/reports/revenue')->assertForbidden();

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/reports/revenue');
    $response->assertOk()
        ->assertJsonPath('summary.total_paid_orders_12m', 1)
        ->assertJsonPath('summary.total_revenue_12m_cents', 12900)
        ->assertJsonCount(12, 'monthly');
});

it('supports magic-byte verified media gallery upload, public serving, listing, and safe deletion', function (): void {
    Storage::fake('local');
    $admin = User::factory()->admin()->create();

    // Create a genuine tiny 1x1 PNG binary payload (passes finfo image/png check)
    $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $file = UploadedFile::fake()->createWithContent('banner-test.png', $pngBinary);

    $upload = $this->actingAs($admin)->post('/api/v1/admin/media', [
        'file' => $file,
        'label' => 'Hero Showcase Banner',
    ]);

    $upload->assertCreated()
        ->assertJsonPath('item.source', 'uploaded')
        ->assertJsonPath('item.mime', 'image/png');

    $filename = (string) $upload->json('item.name');
    expect($filename)->toStartWith('hero-showcase-banner-')->toEndWith('.png');

    $this->actingAs($admin)->getJson('/api/v1/admin/media')
        ->assertOk()
        ->assertJsonFragment(['name' => $filename]);

    // Safe delete removes the uploaded file
    $this->actingAs($admin)->deleteJson("/api/v1/admin/media/{$filename}")
        ->assertOk();

    expect(Storage::disk('local')->exists("media/{$filename}"))->toBeFalse();

    // Fake text disguised as PNG must be rejected by binary finfo check
    $spoofed = UploadedFile::fake()->createWithContent('evil.png', '<?php echo 1; ?>');
    $this->actingAs($admin)->post('/api/v1/admin/media', ['file' => $spoofed], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

it('persists announcement banner, blocks unsafe CTA URLs, and serves read-only system diagnostics', function (): void {
    $admin = User::factory()->admin()->create();

    // Unsafe javascript: URL blocked
    $this->actingAs($admin)->putJson('/api/v1/admin/settings/announcement', [
        'enabled' => true,
        'text' => 'Spring Architecture Audit Slots Open',
        'cta_label' => 'Book Now',
        'cta_url' => 'javascript:alert(1)',
        'tone' => 'accent',
    ])->assertUnprocessable()->assertJsonValidationErrors(['cta_url']);

    // Valid announcement saved and reflected on public bootstrap
    $this->actingAs($admin)->putJson('/api/v1/admin/settings/announcement', [
        'enabled' => true,
        'text' => 'Q4 Architecture & Laravel 13 Consulting Open',
        'cta_label' => 'Explore Packages',
        'cta_url' => '/marketplace',
        'tone' => 'accent',
    ])->assertOk()->assertJsonPath('announcement.enabled', true);

    $this->getJson('/api/v1/bootstrap')
        ->assertOk()
        ->assertJsonPath('site.announcement.enabled', true)
        ->assertJsonPath('site.announcement.text', 'Q4 Architecture & Laravel 13 Consulting Open')
        ->assertJsonPath('site.announcement.cta_url', '/marketplace');

    // Read-only diagnostics + granular cache flush
    $this->actingAs($admin)->getJson('/api/v1/admin/system/diagnostics')
        ->assertOk()
        ->assertJsonStructure([
            'runtime' => ['php_version', 'laravel_version', 'environment', 'database_driver', 'cache_store', 'queue_connection'],
            'cron_jobs' => ['hosting', 'webhooks'],
        ]);

    $this->actingAs($admin)->postJson('/api/v1/admin/cache/flush', [
        'content_cache' => true,
        'og_cache' => true,
        'compiled_views' => false,
    ])->assertOk()->assertJsonPath('flushed', ['content_cache', 'og_cache']);
});
