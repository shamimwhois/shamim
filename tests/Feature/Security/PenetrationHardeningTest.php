<?php

use App\Actions\Commerce\CancelOrder;
use App\Actions\Commerce\CreateOrder;
use App\Actions\Commerce\FulfillOrder;
use App\Enums\LicenseType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PostStatus;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Enums\PurchaseFlow;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\ContentCache;
use Database\Seeders\CommerceSeeder;
use Illuminate\Foundation\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

test('C1: mixed-currency cart price reduction attack is blocked by CreateOrder', function () {
    $this->seed(CommerceSeeder::class);

    $seller = User::factory()->seller()->create();
    $buyer = User::factory()->create();
    $cat = ProductCategory::query()->firstOrFail();

    $usdProduct = Product::query()->where('slug', 'queuelens-pro-horizon-slo')->firstOrFail();

    $bdtProduct = new Product;
    $bdtProduct->forceFill([
        'user_id' => $seller->id,
        'product_category_id' => $cat->id,
        'name' => 'BDT Starter Kit',
        'slug' => 'bdt-starter-kit-c1',
        'tagline' => 'Paid BDT package.',
        'description' => 'Paid BDT package description.',
        'description_html' => '<p>Paid BDT package description.</p>',
        'pricing_model' => PricingModel::OneTime,
        'price_cents' => 100000,
        'currency' => 'BDT',
        'license_type' => LicenseType::Commercial,
        'version' => '1.0.0',
        'status' => ProductStatus::Published,
        'published_at' => now(),
    ])->save();

    app(SiteSettings::class)->set('commerce.currency', 'BDT', 'commerce');

    expect(fn () => app(CreateOrder::class)->handle(
        $buyer,
        collect([$usdProduct, $bdtProduct]),
        PurchaseFlow::Cart,
    ))->toThrow(ValidationException::class);

    expect(Order::query()->where('user_id', $buyer->id)->count())->toBe(0);
});

test('C2: forged bKash cancel/failure callback and unauthenticated order_number enumeration are blocked', function () {
    $this->seed(CommerceSeeder::class);

    $seller = User::factory()->seller()->create();
    $buyer = User::factory()->create();
    $cat = ProductCategory::query()->firstOrFail();

    $bkash = PaymentGateway::query()->where('driver', 'bkash')->firstOrFail();
    $bkash->forceFill([
        'is_enabled' => true,
        'mode' => 'live',
        'public_config' => ['app_key' => 'k', 'username' => 'u'],
        'secret_config' => ['app_secret' => 's', 'password' => 'p'],
    ])->save();

    $product = new Product;
    $product->forceFill([
        'user_id' => $seller->id,
        'product_category_id' => $cat->id,
        'name' => 'BDT Guard Pack',
        'slug' => 'bdt-guard-pack-c2',
        'tagline' => 'Guard pack.',
        'description' => 'Guard pack description.',
        'description_html' => '<p>Guard pack description.</p>',
        'pricing_model' => PricingModel::OneTime,
        'price_cents' => 120000,
        'currency' => 'BDT',
        'license_type' => LicenseType::Commercial,
        'version' => '1.0.0',
        'status' => ProductStatus::Published,
        'published_at' => now(),
    ])->save();

    $order = app(CreateOrder::class)->handle($buyer, collect([$product]), PurchaseFlow::Direct);

    $payment = new Payment;
    $payment->forceFill([
        'order_id' => $order->id,
        'gateway_driver' => 'bkash',
        'mode' => 'live',
        'status' => PaymentStatus::Initiated,
        'amount_cents' => $order->total_cents,
        'currency' => 'BDT',
        'idempotency_key' => 'pay_c2_target',
        'provider_reference' => 'TR_REAL_C2_001',
    ])->save();

    $response = $this->get(route('payments.callback', [
        'driver' => 'bkash',
        'paymentID' => 'TR_REAL_C2_001',
        'status' => 'cancel',
        'payment_id' => $payment->id,
    ]));

    $response->assertRedirect(route('dashboard.orders'));
    expect((string) $response->headers->get('Location'))->not->toContain($order->order_number)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Initiated)
        ->and($order->refresh()->status)->toBe(OrderStatus::Pending);

    $nagad = PaymentGateway::query()->where('driver', 'nagad')->firstOrFail();
    $rsa = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $privPem = '';
    openssl_pkey_export($rsa, $privPem);
    $pubPem = (string) openssl_pkey_get_details($rsa)['key'];

    $nagad->forceFill([
        'is_enabled' => true,
        'mode' => 'live',
        'public_config' => ['merchant_id' => 'M123', 'merchant_number' => '01911000000'],
        'secret_config' => ['merchant_private_key' => $privPem, 'nagad_public_key' => $pubPem],
    ])->save();

    Http::fake();

    $this->postJson(route('webhooks.payments', ['driver' => 'nagad']), [
        'payment_ref_id' => '../../admin/internal?x=1',
        'status' => 'CANCELLED',
    ])->assertStatus(400);

    Http::assertNothingSent();
});

test('H1: path traversal in Seller product version is rejected via the API', function () {
    $this->seed(CommerceSeeder::class);
    Storage::fake('local');

    $seller = User::factory()->seller()->create();
    $catId = ProductCategory::query()->firstOrFail()->id;

    $this->actingAs($seller)
        ->postJson('/api/v1/seller/products', [
            'name' => 'Traversal Probe',
            'product_category_id' => $catId,
            'tagline' => 'Testing path traversal defense.',
            'description' => 'Testing version sanitization in PHP 8.5 API.',
            'pricing_model' => 'one_time',
            'price_cents' => 1900,
            'currency' => 'USD',
            'license_type' => 'commercial',
            'version' => '../victim-v1.0.0',
            'status' => ProductStatus::Draft->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('version');

    expect(Product::query()->where('name', 'Traversal Probe')->exists())->toBeFalse();
});

test('H3 & M1: cancelled/refunded orders cannot be fulfilled and admin cannot initiate payment on buyer order', function () {
    $this->seed(CommerceSeeder::class);

    $buyer = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::query()->where('slug', 'querybudget-ci-guard')->firstOrFail();

    $order = app(CreateOrder::class)->handle($buyer, collect([$product]), PurchaseFlow::PayLater);

    // M1: Admin cannot trigger initiatePayment on another buyer's order.
    $this->actingAs($admin)
        ->postJson("/api/v1/orders/{$order->order_number}/pay", ['gateway_driver' => 'stripe'])
        ->assertForbidden();

    // H3: Cancelled order cannot be fulfilled later by a late webhook.
    app(CancelOrder::class)->handle($order, 'Buyer cancelled');

    expect(fn () => app(FulfillOrder::class)->handle($order))
        ->toThrow(DomainException::class);

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($buyer->ownsProduct($product))->toBeFalse();

    // Paid order cannot be re-verified as manual.
    $freeProduct = Product::query()->where('slug', 'media-library-for-laravel')->firstOrFail();
    $paidOrder = app(CreateOrder::class)->handle($buyer, collect([$freeProduct]), PurchaseFlow::Free);

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/orders/{$paidOrder->order_number}/verify-manual")
        ->assertUnprocessable();

    expect($paidOrder->refresh()->status)->toBe(OrderStatus::Paid);
});

test('H4: RSS feed escapes HTML/XSS payloads inside post excerpts', function () {
    $author = User::factory()->admin()->create();
    Post::factory()->published()->create([
        'user_id' => $author->id,
        'title' => 'RSS Escaping Proof',
        'excerpt' => '<script>alert("xss")</script> Safe summary',
    ]);

    $xml = $this->get(route('feed'))->assertOk()->getContent();

    expect($xml)->not->toContain('<script>alert("xss")</script>')
        ->and($xml)->toContain('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;');
});

test('M2: soft-deleting a purchased product does not crash buyer download, API orders, or invoice', function () {
    $this->seed(CommerceSeeder::class);

    $buyer = User::factory()->create();
    $freeProduct = Product::query()->where('slug', 'media-library-for-laravel')->firstOrFail();

    $order = app(CreateOrder::class)->handle($buyer, collect([$freeProduct]), PurchaseFlow::Free);
    $entitlement = Entitlement::query()->where('order_id', $order->id)->firstOrFail();

    $freeProduct->delete();

    $this->actingAs($buyer)->get(route('downloads.show', $entitlement))->assertOk();
    $this->actingAs($buyer)->getJson('/api/v1/orders')->assertOk();
    $this->actingAs($buyer)->get(route('orders.invoice', $order))->assertOk();
});

test('M3 & M6: CV upload rejects spoofed non-PDF files and CV downloads do not flush global ContentCache', function () {
    Storage::fake('local');

    $admin = User::factory()->admin()->create();

    $spoofed = UploadedFile::fake()->createWithContent('evil.pdf', '<html><script>alert(1)</script></html>');

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/settings/cv', ['cv_pdf' => $spoofed])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cv_pdf');

    $validPdf = UploadedFile::fake()->createWithContent('real-cv.pdf', "%PDF-1.4\n1 0 obj <<>> endobj\n%%EOF\n");

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/settings/cv', ['cv_pdf' => $validPdf])
        ->assertCreated();

    $versionBefore = ContentCache::version();

    $download = $this->get(route('cv.download'))->assertOk();
    $download->assertHeader('Content-Security-Policy', 'sandbox');

    expect(ContentCache::version())->toBe($versionBefore)
        ->and(app(SiteSettings::class)->cvDownloadsCount())->toBe(1);
});

test('M8, L2, L3: Stripe partial refund preserves access, draft user cannot archive published post, and authenticated API carries no-store + COOP/CORP headers', function () {
    $this->seed(CommerceSeeder::class);
    $user = User::factory()->create();

    // M8: Stripe partial charge.refunded webhook does NOT revoke customer license.
    $webhookSecret = 'whsec_partial_refund_guard';
    $stripe = PaymentGateway::query()->where('driver', 'stripe')->firstOrFail();
    $stripe->forceFill([
        'is_enabled' => true,
        'mode' => 'live',
        'public_config' => ['publishable_key' => 'pk_live_partial'],
        'secret_config' => ['secret_key' => 'sk_live_partial', 'webhook_secret' => $webhookSecret],
    ])->save();

    $product = Product::query()->where('slug', 'querybudget-ci-guard')->firstOrFail();
    $order = app(CreateOrder::class)->handle($user, collect([$product]), PurchaseFlow::Direct);
    $payment = new Payment;
    $payment->forceFill([
        'order_id' => $order->id,
        'gateway_driver' => 'stripe',
        'mode' => 'live',
        'status' => PaymentStatus::Succeeded,
        'amount_cents' => $order->total_cents,
        'currency' => 'USD',
        'idempotency_key' => 'pay_partial_001',
        'provider_reference' => 'pi_partial_001',
        'paid_at' => now(),
    ])->save();
    app(FulfillOrder::class)->handle($order, $payment);

    $partialPayload = json_encode([
        'id' => 'evt_partial_refund_001',
        'type' => 'charge.refunded',
        'data' => [
            'object' => [
                'id' => 'ch_partial_001',
                'payment_intent' => 'pi_partial_001',
                'refunded' => false,
                'amount' => $order->total_cents,
                'amount_refunded' => 500,
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $ts = time();
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1=".hash_hmac('sha256', $ts.'.'.$partialPayload, $webhookSecret)],
        $partialPayload,
    )->assertOk()->assertJson(['action' => 'ignore']);

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($user->ownsProduct($product))->toBeTrue();

    // L2: Plain User without PublishPost cannot archive their own published post.
    $publishedPost = Post::factory()->published()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->postJson("/api/v1/dashboard/posts/{$publishedPost->id}/archive")
        ->assertForbidden();

    expect($publishedPost->refresh()->status)->toBe(PostStatus::Published);

    // L3: Authenticated API sets no-store Cache-Control + COOP/CORP and SPA shell hides exact Laravel version.
    $apiResponse = $this->actingAs($user)->getJson('/api/v1/dashboard/overview')->assertOk();
    $apiResponse->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    $apiResponse->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    expect((string) $apiResponse->headers->get('Cache-Control'))->toContain('no-store');

    $homeHtml = $this->get(route('home'))->assertOk()->getContent();
    expect($homeHtml)->not->toContain('Laravel '.Application::VERSION);
});
