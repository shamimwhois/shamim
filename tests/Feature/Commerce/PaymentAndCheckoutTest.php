<?php

use App\Actions\Commerce\InitiatePayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\CartItem;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use Database\Seeders\CommerceSeeder;
use Database\Seeders\PaymentGatewaySeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

function signStripePayload(string $payload, string $webhookSecret, ?int $timestamp = null): string
{
    $ts = $timestamp ?? time();
    $sig = hash_hmac('sha256', $ts.'.'.$payload, $webhookSecret);

    return "t={$ts},v1={$sig}";
}

function configureRealStripe(string $webhookSecret = 'whsec_test_real_signing_secret_001'): PaymentGateway
{
    $gateway = PaymentGateway::query()->where('driver', 'stripe')->firstOrFail();
    $gateway->forceFill([
        'is_enabled' => true,
        'mode' => 'live',
        'supported_currencies' => ['USD', 'EUR', 'GBP'],
        'public_config' => ['publishable_key' => 'pk_live_real_configured_key'],
        'secret_config' => [
            'secret_key' => 'sk_live_real_configured_secret',
            'webhook_secret' => $webhookSecret,
        ],
        'last_verified_at' => now(),
    ])->save();

    return $gateway->refresh();
}

test('zero-simulation policy: only 7 real gateways exist, all disabled by default, and unconfigured gateways cannot be enabled or used', function () {
    $this->seed(CommerceSeeder::class);

    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create();
    $product = Product::query()->where('slug', 'querybudget-ci-guard')->firstOrFail();

    $drivers = PaymentGateway::query()->orderBy('sort_order')->pluck('driver')->all();

    expect($drivers)->toBe(['stripe', 'binance', 'crypto', 'sslcommerz', 'bkash', 'nagad', 'manual'])
        ->and(PaymentGateway::query()->where('is_enabled', true)->count())->toBe(0)
        ->and(PaymentGateway::query()->where('mode', '!=', 'live')->count())->toBe(0)
        ->and(app(PaymentGatewayManager::class)->availableForCurrency('USD'))->toHaveCount(0)
        ->and(app(PaymentGatewayManager::class)->availableForCurrency('BDT'))->toHaveCount(0);

    $this->getJson('/api/v1/gateways?currency=USD')
        ->assertOk()
        ->assertJsonCount(0, 'gateways');

    foreach (['stripe', 'binance', 'crypto', 'sslcommerz', 'bkash', 'nagad', 'manual'] as $driver) {
        $this->actingAs($admin)
            ->putJson("/api/v1/admin/payments/{$driver}", [
                'is_enabled' => true,
                'mode' => 'live',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_enabled');

        expect(PaymentGateway::query()->where('driver', $driver)->value('is_enabled'))->toBeFalsy();
    }

    DB::table('payment_gateways')->where('driver', 'stripe')->update(['is_enabled' => true]);

    expect(app(PaymentGatewayManager::class)->availableForCurrency('USD'))->toHaveCount(0);

    $order = new Order;
    $order->forceFill([
        'order_number' => 'ORD-2026-99001',
        'invoice_number' => 'INV-2026-99001',
        'user_id' => $buyer->id,
        'status' => OrderStatus::Pending,
        'purchase_flow' => 'direct',
        'currency' => 'USD',
        'subtotal_cents' => $product->price_cents,
        'tax_rate_bps' => 0,
        'tax_cents' => 0,
        'total_cents' => $product->price_cents,
        'platform_commission_cents' => 0,
        'billing_name' => $buyer->name,
        'billing_email' => $buyer->email,
    ])->save();

    expect(fn () => app(InitiatePayment::class)->handle($order, 'stripe'))
        ->toThrow(ValidationException::class);

    $this->postJson(route('webhooks.payments', ['driver' => 'stripe']), ['id' => 'evt_unconfigured'])
        ->assertForbidden();
});

test('scenario A: customer claims a free package via API, gets sequential invoice, active license, and protected download', function () {
    $this->seed(CommerceSeeder::class);

    $buyer = User::factory()->create();
    $stranger = User::factory()->create();
    $freeProduct = Product::query()->where('slug', 'media-library-for-laravel')->firstOrFail();

    $this->actingAs($buyer)
        ->postJson('/api/v1/orders', [
            'flow' => 'free',
            'product_ids' => [$freeProduct->id],
        ])
        ->assertCreated()
        ->assertJsonPath('order.status', 'paid')
        ->assertJsonPath('order.total_cents', 0);

    $order = Order::query()->where('user_id', $buyer->id)->latest('id')->firstOrFail();
    $entitlement = Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $freeProduct->id)->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->total_cents)->toBe(0)
        ->and($order->invoice_number)->toMatch('/^INV-\d{4}-\d{5}$/')
        ->and($entitlement->isActive())->toBeTrue();

    $this->actingAs($buyer)
        ->get(route('orders.invoice', $order))
        ->assertOk()
        ->assertSee($order->invoice_number)
        ->assertSee($freeProduct->name);

    $this->actingAs($buyer)
        ->get(route('downloads.show', $entitlement))
        ->assertOk();

    $this->actingAs($stranger)->get(route('orders.invoice', $order))->assertForbidden();
    $this->actingAs($stranger)->get(route('downloads.show', $entitlement))->assertForbidden();
    $this->actingAs($stranger)->getJson("/api/v1/orders/{$order->order_number}")->assertForbidden();
});

test('scenario B: direct buy-now via real Stripe Checkout verifies HMAC, rejects stale/forged/tampered webhooks, fulfills idempotently, and refunds via Stripe API', function () {
    $this->seed(CommerceSeeder::class);
    $webhookSecret = 'whsec_live_stripe_e2e_secret_001';
    configureRealStripe($webhookSecret);

    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create();
    $paidProduct = Product::query()->where('slug', 'querybudget-ci-guard')->firstOrFail();

    Http::fake([
        'https://api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_live_test_session_001',
            'url' => 'https://checkout.stripe.com/c/pay/cs_live_test_session_001',
        ], 200),
        'https://api.stripe.com/v1/refunds' => Http::response([
            'id' => 're_live_refund_001',
            'status' => 'succeeded',
        ], 200),
    ]);

    $createRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', [
            'flow' => 'direct',
            'product_ids' => [$paidProduct->id],
        ])
        ->assertCreated();

    $orderNumber = (string) $createRes->json('order.order_number');

    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", [
            'gateway_driver' => 'stripe',
        ])
        ->assertOk()
        ->assertJsonPath('redirect_url', 'https://checkout.stripe.com/c/pay/cs_live_test_session_001');

    $order = Order::query()->where('order_number', $orderNumber)->with('items')->firstOrFail();
    $payment = Payment::query()->where('order_id', $order->id)->latest('id')->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($payment->status)->toBe(PaymentStatus::Initiated)
        ->and($payment->provider_reference)->toBe('cs_live_test_session_001')
        ->and($order->items->first()->seller_net_cents)->toBeGreaterThan(0);

    Http::assertSent(function (HttpClientRequest $request) use ($payment): bool {
        return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Idempotency-Key', $payment->idempotency_key)
            && $request->hasHeader('Authorization', 'Bearer sk_live_real_configured_secret');
    });

    $validPayload = json_encode([
        'id' => 'evt_live_stripe_001',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_live_test_session_001',
                'payment_intent' => 'pi_live_intent_001',
                'payment_status' => 'paid',
                'amount_total' => $payment->amount_cents,
                'currency' => strtolower($payment->currency),
                'client_reference_id' => $order->order_number,
                'metadata' => [
                    'payment_id' => (string) $payment->id,
                    'order_number' => $order->order_number,
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    // 1. Forged signature rejected (400)
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=forged_hex_sig'],
        $validPayload,
    )->assertStatus(400);

    // 2. Expired timestamp rejected (400)
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => signStripePayload($validPayload, $webhookSecret, time() - 600)],
        $validPayload,
    )->assertStatus(400);

    // 3. Tampered amount rejected (400)
    $tamperedPayload = json_encode([
        'id' => 'evt_live_stripe_tampered_amount',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_live_test_session_001',
                'payment_intent' => 'pi_live_intent_001',
                'payment_status' => 'paid',
                'amount_total' => 100,
                'currency' => strtolower($payment->currency),
                'client_reference_id' => $order->order_number,
                'metadata' => [
                    'payment_id' => (string) $payment->id,
                    'order_number' => $order->order_number,
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => signStripePayload($tamperedPayload, $webhookSecret)],
        $tamperedPayload,
    )->assertStatus(400);

    expect($order->refresh()->status)->toBe(OrderStatus::Pending);

    // 4. Valid signed checkout.session.completed fulfills order
    $validHeader = signStripePayload($validPayload, $webhookSecret);
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $validHeader],
        $validPayload,
    )->assertOk();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->provider_reference)->toBe('pi_live_intent_001')
        ->and(Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $paidProduct->id)->active()->count())->toBe(1);

    // 5. Duplicate replay is idempotent
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $validHeader],
        $validPayload,
    )->assertOk()->assertJson(['status' => 'duplicate_ignored']);

    // 6. Admin refund via API calls Stripe /v1/refunds and revokes entitlement
    $entitlement = Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $paidProduct->id)->firstOrFail();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/orders/{$order->order_number}/refund", ['reason' => 'Customer request'])
        ->assertOk()
        ->assertJsonPath('order.status', 'refunded');

    Http::assertSent(function (HttpClientRequest $request): bool {
        return $request->url() === 'https://api.stripe.com/v1/refunds'
            && $request['payment_intent'] === 'pi_live_intent_001';
    });

    expect($order->refresh()->status)->toBe(OrderStatus::Refunded);
    $this->actingAs($buyer)->get(route('downloads.show', $entitlement))->assertForbidden();
});

test('scenario C: cart save-for-later, pay-later pending invoice, and resume payment via real Stripe complete cleanly', function () {
    $this->seed(CommerceSeeder::class);
    $webhookSecret = 'whsec_live_resume_secret_002';
    configureRealStripe($webhookSecret);

    $buyer = User::factory()->create();
    $product = Product::query()->where('slug', 'queuelens-pro-horizon-slo')->firstOrFail();

    Http::fake([
        'https://api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_live_resume_002',
            'url' => 'https://checkout.stripe.com/c/pay/cs_live_resume_002',
        ], 200),
    ]);

    // Save for later, then move to active cart
    $this->actingAs($buyer)
        ->postJson('/api/v1/cart', ['product_id' => $product->id, 'saved_for_later' => true])
        ->assertCreated()
        ->assertJsonPath('cart_count', 0);

    $this->actingAs($buyer)
        ->postJson('/api/v1/cart', ['product_id' => $product->id, 'saved_for_later' => false])
        ->assertCreated()
        ->assertJsonPath('cart_count', 1);

    // Create Pay-Later order from active cart
    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', ['flow' => 'pay_later'])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');
    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->expires_at)->not->toBeNull()
        ->and(CartItem::query()->where('user_id', $buyer->id)->where('list_type', CartItem::LIST_CART)->count())->toBe(0);

    $this->actingAs($buyer)
        ->get(route('orders.invoice', $order))
        ->assertOk()
        ->assertSee($order->invoice_number)
        ->assertSee('Complete payment');

    // Resume payment via API
    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$order->order_number}/pay", ['gateway_driver' => 'stripe'])
        ->assertOk()
        ->assertJsonPath('redirect_url', 'https://checkout.stripe.com/c/pay/cs_live_resume_002');

    $payment = Payment::query()->where('order_id', $order->id)->latest('id')->firstOrFail();

    $payload = json_encode([
        'id' => 'evt_live_resume_002',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_live_resume_002',
                'payment_intent' => 'pi_live_resume_002',
                'payment_status' => 'paid',
                'amount_total' => $payment->amount_cents,
                'currency' => strtolower($payment->currency),
                'client_reference_id' => $order->order_number,
                'metadata' => [
                    'payment_id' => (string) $payment->id,
                    'order_number' => $order->order_number,
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => signStripePayload($payload, $webhookSecret)],
        $payload,
    )->assertOk();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($buyer->ownsProduct($product))->toBeTrue();
});

test('scenario D: admin configures real manual bank instructions, verifies TxID approval, and revokes download on refund', function () {
    $this->seed(CommerceSeeder::class);

    $buyer = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::query()->where('slug', 'atlas-ledger-blueprint')->firstOrFail();

    // Too-short instructions blocked
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/manual', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => ['instructions' => 'too short'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_enabled');

    // Valid instructions succeed
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/manual', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => [
                'instructions' => 'Wire exact total to Corporate Treasury Account and submit your verified bank reference ID.',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('gateway.is_enabled', true);

    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', [
            'flow' => 'direct',
            'product_ids' => [$product->id],
        ])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');

    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", [
            'gateway_driver' => 'manual',
            'manual_sender' => 'BRAC Bank / Account Ending 4421',
            'manual_reference' => 'WIRE-REF-20261206-991',
        ])
        ->assertOk()
        ->assertJsonPath('awaiting_manual_review', true);

    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Processing)
        ->and($buyer->ownsProduct($product))->toBeFalse();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/orders/{$order->order_number}/verify-manual")
        ->assertOk()
        ->assertJsonPath('order.status', 'paid');

    $entitlement = Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $product->id)->firstOrFail();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($buyer->ownsProduct($product))->toBeTrue();

    $this->actingAs($buyer)->get(route('downloads.show', $entitlement))->assertOk();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/orders/{$order->order_number}/refund")
        ->assertOk();

    expect($order->refresh()->status)->toBe(OrderStatus::Refunded)
        ->and($buyer->ownsProduct($product))->toBeFalse();

    $this->actingAs($buyer)->get(route('downloads.show', $entitlement))->assertForbidden();
});

test('admin gateway secrets are AES-256 encrypted at rest, never leaked in API JSON, and enforce live vs test key prefix safety', function () {
    $this->seed(CommerceSeeder::class);
    $admin = User::factory()->admin()->create();

    // Live mode with sk_test_ key rejected
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/stripe', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => ['publishable_key' => 'pk_live_valid_001'],
            'secret_config' => [
                'secret_key' => 'sk_test_wrong_mode_key',
                'webhook_secret' => 'whsec_valid_001',
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_enabled');

    expect(PaymentGateway::query()->where('driver', 'stripe')->value('is_enabled'))->toBeFalsy();

    // Valid live keys succeed and encrypt at rest
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/stripe', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => ['publishable_key' => 'pk_live_real_001'],
            'secret_config' => [
                'secret_key' => 'sk_live_super_secret_xyz',
                'webhook_secret' => 'whsec_super_secret_abc',
            ],
        ])
        ->assertOk();

    $rawDbSecret = DB::table('payment_gateways')
        ->where('driver', 'stripe')
        ->value('secret_config');

    expect($rawDbSecret)->not->toContain('sk_live_super_secret_xyz')
        ->and($rawDbSecret)->not->toContain('whsec_super_secret_abc');

    $json = $this->actingAs($admin)
        ->getJson('/api/v1/admin/payments')
        ->assertOk()
        ->getContent();

    expect($json)->not->toContain('sk_live_super_secret_xyz')
        ->and($json)->not->toContain('whsec_super_secret_abc');

    $this->seed(PaymentGatewaySeeder::class);

    $reloaded = PaymentGateway::query()->where('driver', 'stripe')->firstOrFail();

    expect($reloaded->is_enabled)->toBeTrue()
        ->and($reloaded->secret('secret_key'))->toBe('sk_live_super_secret_xyz');
});

test('seller studio API enforces RBAC, requires review approval before publishing, and stores private artifacts', function () {
    $this->seed(CommerceSeeder::class);
    Storage::fake('local');

    $user = User::factory()->create();
    $seller = User::factory()->seller()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($user)->getJson('/api/v1/seller/products')->assertForbidden();
    $this->actingAs($seller)->getJson('/api/v1/seller/products')->assertOk();

    $categoryId = ProductCategory::query()->firstOrFail()->id;

    $tmpZip = tempnam(sys_get_temp_dir(), 'rcb_');
    $zip = new ZipArchive;
    $zip->open((string) $tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('README.md', '# Redis Circuit Breaker');
    $zip->close();

    $this->actingAs($seller)
        ->post('/api/v1/seller/products', [
            'name' => 'Redis Circuit Breaker',
            'product_category_id' => $categoryId,
            'tagline' => 'Deterministic circuit breaking for Laravel queues and HTTP clients.',
            'description' => "## Overview\n\nBattle-tested Redis sliding window circuit breaker.",
            'pricing_model' => 'one_time',
            'price_cents' => 3900,
            'currency' => 'USD',
            'license_type' => 'commercial',
            'version' => '1.0.0',
            'status' => ProductStatus::Published->value,
            'artifact' => new UploadedFile((string) $tmpZip, 'redis-circuit-breaker.zip', 'application/zip', null, true),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('product.status', ProductStatus::Submitted->value);

    $created = Product::query()->where('name', 'Redis Circuit Breaker')->firstOrFail();

    expect($created->user_id)->toBe($seller->id)
        ->and($created->price_cents)->toBe(3900)
        ->and($created->status)->toBe(ProductStatus::Submitted)
        ->and($created->published_at)->toBeNull()
        ->and($created->artifact_path)->not->toBeNull();

    Storage::disk('local')->assertExists($created->artifact_path);

    // Unreviewed package must remain hidden from public catalog
    $this->getJson("/api/v1/products/{$created->slug}")->assertNotFound();

    // Seller cannot self-approve
    $this->actingAs($seller)
        ->postJson("/api/v1/seller/products/{$created->id}/review", ['decision' => 'approve'])
        ->assertForbidden();

    // Admin reviewer approves -> package becomes live in marketplace
    $this->actingAs($admin)
        ->postJson("/api/v1/seller/products/{$created->id}/review", ['decision' => 'approve'])
        ->assertOk()
        ->assertJsonPath('product.status', ProductStatus::Published->value);

    $this->getJson("/api/v1/products/{$created->slug}")
        ->assertOk()
        ->assertJsonPath('product.name', 'Redis Circuit Breaker');
});
