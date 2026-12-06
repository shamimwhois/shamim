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
use Livewire\Livewire;

/**
 * Helper to generate a real Stripe-Signature header using HMAC-SHA256.
 */
function signStripePayload(string $payload, string $webhookSecret, ?int $timestamp = null): string
{
    $ts = $timestamp ?? time();
    $sig = hash_hmac('sha256', $ts.'.'.$payload, $webhookSecret);

    return "t={$ts},v1={$sig}";
}

/**
 * Configure and enable Stripe in live mode through real encrypted storage.
 */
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

test('zero-simulation policy: only 5 real gateways exist, all disabled by default, and unconfigured gateways cannot be enabled or used', function () {
    $this->seed(CommerceSeeder::class);

    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create();
    $product = Product::query()->where('slug', 'querybudget-ci-guard')->firstOrFail();

    $drivers = PaymentGateway::query()->orderBy('sort_order')->pluck('driver')->all();

    expect($drivers)->toBe(['stripe', 'sslcommerz', 'bkash', 'nagad', 'manual'])
        ->and(PaymentGateway::query()->where('is_enabled', true)->count())->toBe(0)
        ->and(PaymentGateway::query()->where('mode', '!=', 'live')->count())->toBe(0)
        ->and(app(PaymentGatewayManager::class)->availableForCurrency('USD'))->toHaveCount(0)
        ->and(app(PaymentGatewayManager::class)->availableForCurrency('BDT'))->toHaveCount(0);

    // Admin attempting to toggle ON any unconfigured gateway must be blocked.
    foreach (['stripe', 'sslcommerz', 'bkash', 'nagad', 'manual'] as $driver) {
        Livewire::actingAs($admin)
            ->test('pages::admin.payments')
            ->call('toggleGateway', $driver)
            ->assertHasErrors(['isEnabled']);

        expect(PaymentGateway::query()->where('driver', $driver)->value('is_enabled'))->toBeFalsy();
    }

    // Even if is_enabled were forced directly in the database without credentials,
    // checkout, InitiatePayment, and webhooks MUST still refuse to accept it.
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

test('scenario A: customer claims a free package, gets sequential invoice, active license, and protected download', function () {
    $this->seed(CommerceSeeder::class);

    $buyer = User::factory()->create();
    $stranger = User::factory()->create();
    $freeProduct = Product::query()->where('slug', 'media-library-for-laravel')->firstOrFail();

    Livewire::actingAs($buyer)
        ->test('pages::marketplace.show', ['package' => $freeProduct->slug])
        ->call('claimFree')
        ->assertRedirect();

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

    Livewire::actingAs($buyer)
        ->test('pages::commerce.checkout', ['product' => $paidProduct->slug])
        ->set('selectedGateway', 'stripe')
        ->call('payNow')
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_live_test_session_001');

    $order = Order::query()->where('user_id', $buyer->id)->with('items')->latest('id')->firstOrFail();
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

    // 1. Forged signature MUST be rejected (400).
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=forged_hex_sig'],
        $validPayload,
    )->assertStatus(400);

    // 2. Expired timestamp (> 5 minutes old) MUST be rejected (400).
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => signStripePayload($validPayload, $webhookSecret, time() - 600)],
        $validPayload,
    )->assertStatus(400);

    // 3. Tampered amount_total MUST be rejected (400) even with a valid signature!
    $tamperedPayload = json_encode([
        'id' => 'evt_live_stripe_tampered_amount',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_live_test_session_001',
                'payment_intent' => 'pi_live_intent_001',
                'payment_status' => 'paid',
                'amount_total' => 100, // $1.00 instead of $29.00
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
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => signStripePayload($tamperedPayload, $webhookSecret)],
        $tamperedPayload,
    )->assertStatus(400);

    expect($order->refresh()->status)->toBe(OrderStatus::Pending);

    // 4. Valid signed checkout.session.completed fulfills order and captures payment_intent pi_...
    $validHeader = signStripePayload($validPayload, $webhookSecret);
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $validHeader],
        $validPayload,
    )->assertOk();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->provider_reference)->toBe('pi_live_intent_001')
        ->and(Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $paidProduct->id)->active()->count())->toBe(1);

    // 5. Replaying the exact same event_id is strictly idempotent.
    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $validHeader],
        $validPayload,
    )->assertOk()->assertJson(['status' => 'duplicate_ignored']);

    expect(Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $paidProduct->id)->count())->toBe(1);

    // 6. Admin refund calls Stripe /v1/refunds using payment_intent pi_live_intent_001 and revokes download.
    $entitlement = Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $paidProduct->id)->firstOrFail();

    Livewire::actingAs($admin)
        ->test('pages::admin.orders')
        ->call('refundOrder', $order->id);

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

    Livewire::actingAs($buyer)
        ->test('pages::marketplace.show', ['package' => $product->slug])
        ->call('toggleSaved')
        ->assertSet('isSaved', true);

    $saved = CartItem::query()->where('user_id', $buyer->id)->where('list_type', CartItem::LIST_SAVED)->firstOrFail();

    Livewire::actingAs($buyer)
        ->test('pages::commerce.cart')
        ->call('moveToCart', $saved->id);

    expect(CartItem::query()->where('user_id', $buyer->id)->where('list_type', CartItem::LIST_CART)->count())->toBe(1);

    Livewire::actingAs($buyer)
        ->test('pages::commerce.checkout')
        ->call('payLater')
        ->assertRedirect();

    $order = Order::query()->where('user_id', $buyer->id)->latest('id')->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->expires_at)->not->toBeNull()
        ->and(CartItem::query()->where('user_id', $buyer->id)->where('list_type', CartItem::LIST_CART)->count())->toBe(0);

    $this->actingAs($buyer)
        ->get(route('orders.invoice', $order))
        ->assertOk()
        ->assertSee($order->invoice_number)
        ->assertSee('Complete payment');

    // Resume payment on /checkout/order/{order} via real configured Stripe.
    Livewire::actingAs($buyer)
        ->test('pages::commerce.checkout', ['order' => $order])
        ->set('selectedGateway', 'stripe')
        ->call('payNow')
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_live_resume_002');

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
        [],
        [],
        [],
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

    // Admin must provide real instructions (at least 15 chars) before manual gateway can be enabled.
    Livewire::actingAs($admin)
        ->test('pages::admin.payments')
        ->call('editGateway', 'manual')
        ->set('isEnabled', true)
        ->set('publicFields.instructions', 'too short')
        ->call('saveGateway')
        ->assertHasErrors(['isEnabled']);

    Livewire::actingAs($admin)
        ->test('pages::admin.payments')
        ->call('editGateway', 'manual')
        ->set('isEnabled', true)
        ->set('publicFields.instructions', 'Wire exact total to Corporate Treasury Account and submit your verified bank reference ID.')
        ->call('saveGateway')
        ->assertHasNoErrors();

    Livewire::actingAs($buyer)
        ->test('pages::commerce.checkout', ['product' => $product->slug])
        ->set('selectedGateway', 'manual')
        ->set('manualSender', 'BRAC Bank / Account Ending 4421')
        ->set('manualReference', 'WIRE-REF-20261206-991')
        ->call('payNow')
        ->assertRedirect();

    $order = Order::query()->where('user_id', $buyer->id)->latest('id')->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Processing)
        ->and($buyer->ownsProduct($product))->toBeFalse();

    Livewire::actingAs($admin)
        ->test('pages::admin.orders')
        ->call('approveManualPayment', $order->id);

    $entitlement = Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $product->id)->firstOrFail();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($buyer->ownsProduct($product))->toBeTrue();

    $this->actingAs($buyer)->get(route('downloads.show', $entitlement))->assertOk();

    Livewire::actingAs($admin)
        ->test('pages::admin.orders')
        ->call('refundOrder', $order->id);

    expect($order->refresh()->status)->toBe(OrderStatus::Refunded)
        ->and($buyer->ownsProduct($product))->toBeFalse();

    $this->actingAs($buyer)->get(route('downloads.show', $entitlement))->assertForbidden();
});

test('admin gateway secrets are AES-256 encrypted at rest, never leaked in HTML, and enforce live vs test key prefix safety', function () {
    $this->seed(CommerceSeeder::class);
    $admin = User::factory()->admin()->create();

    // Live mode with sk_test_ key MUST be rejected before enabling.
    Livewire::actingAs($admin)
        ->test('pages::admin.payments')
        ->call('editGateway', 'stripe')
        ->set('isEnabled', true)
        ->set('mode', 'live')
        ->set('publicFields.publishable_key', 'pk_live_valid_001')
        ->set('secretFields.secret_key', 'sk_test_wrong_mode_key')
        ->set('secretFields.webhook_secret', 'whsec_valid_001')
        ->call('saveGateway')
        ->assertHasErrors(['isEnabled']);

    expect(PaymentGateway::query()->where('driver', 'stripe')->value('is_enabled'))->toBeFalsy();

    // Valid live keys pass validation and encrypt secrets at rest.
    Livewire::actingAs($admin)
        ->test('pages::admin.payments')
        ->call('editGateway', 'stripe')
        ->set('isEnabled', true)
        ->set('mode', 'live')
        ->set('publicFields.publishable_key', 'pk_live_real_001')
        ->set('secretFields.secret_key', 'sk_live_super_secret_xyz')
        ->set('secretFields.webhook_secret', 'whsec_super_secret_abc')
        ->call('saveGateway')
        ->assertHasNoErrors();

    $rawDbSecret = DB::table('payment_gateways')
        ->where('driver', 'stripe')
        ->value('secret_config');

    expect($rawDbSecret)->not->toContain('sk_live_super_secret_xyz')
        ->and($rawDbSecret)->not->toContain('whsec_super_secret_abc');

    $this->actingAs($admin)
        ->get(route('admin.payments'))
        ->assertOk()
        ->assertDontSee('sk_live_super_secret_xyz')
        ->assertDontSee('whsec_super_secret_abc');

    // Re-running PaymentGatewaySeeder MUST preserve existing configured live credentials.
    $this->seed(PaymentGatewaySeeder::class);

    $reloaded = PaymentGateway::query()->where('driver', 'stripe')->firstOrFail();

    expect($reloaded->is_enabled)->toBeTrue()
        ->and($reloaded->secret('secret_key'))->toBe('sk_live_super_secret_xyz');
});

test('seller studio enforces RBAC and lets sellers publish new packages with private artifacts', function () {
    $this->seed(CommerceSeeder::class);
    Storage::fake('local');

    $user = User::factory()->create();
    $seller = User::factory()->seller()->create();

    $this->actingAs($user)->get(route('seller.products.index'))->assertForbidden();
    $this->actingAs($seller)->get(route('seller.products.index'))->assertOk();

    $categoryId = ProductCategory::query()->firstOrFail()->id;

    Livewire::actingAs($seller)
        ->test('pages::seller.product-edit')
        ->set('name', 'Redis Circuit Breaker')
        ->set('productCategoryId', $categoryId)
        ->set('tagline', 'Deterministic circuit breaking for Laravel queues and HTTP clients.')
        ->set('description', "## Overview\n\nBattle-tested Redis sliding window circuit breaker.")
        ->set('pricingModel', 'one_time')
        ->set('price', '39.00')
        ->set('currency', 'USD')
        ->set('licenseType', 'commercial')
        ->set('version', '1.0.0')
        ->set('status', ProductStatus::Published->value)
        ->set('artifact', UploadedFile::fake()->create('redis-circuit-breaker.zip', 128, 'application/zip'))
        ->call('save')
        ->assertHasNoErrors();

    $created = Product::query()->where('name', 'Redis Circuit Breaker')->firstOrFail();

    expect($created->user_id)->toBe($seller->id)
        ->and($created->price_cents)->toBe(3900)
        ->and($created->artifact_path)->not->toBeNull();

    Storage::disk('local')->assertExists($created->artifact_path);

    $this->get(route('marketplace.show', $created->slug))
        ->assertOk()
        ->assertSee('Redis Circuit Breaker');
});
