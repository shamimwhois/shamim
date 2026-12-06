<?php

use App\Enums\LicenseType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\Payments\Drivers\BkashDriver;
use Database\Seeders\CommerceSeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function createBdtProduct(User $seller, int $priceCents = 250000): Product
{
    $category = ProductCategory::query()->firstOrFail();
    $artifactPath = 'products/bdt-package-v1.0.0.txt';
    Storage::disk('local')->put($artifactPath, 'Real BDT digital release package.');

    $product = new Product;
    $product->forceFill([
        'user_id' => $seller->id,
        'product_category_id' => $category->id,
        'name' => 'Bangladesh Payment SDK Pack',
        'slug' => 'bd-payment-sdk-'.uniqid(),
        'tagline' => 'Production Laravel BDT checkout adapters.',
        'description' => 'Production package for BDT checkout verification.',
        'description_html' => '<p>Production package for BDT checkout verification.</p>',
        'pricing_model' => PricingModel::OneTime,
        'price_cents' => $priceCents,
        'currency' => 'BDT',
        'license_type' => LicenseType::Commercial,
        'version' => '1.0.0',
        'artifact_disk' => 'local',
        'artifact_path' => $artifactPath,
        'artifact_name' => 'bdt-package-v1.0.0.txt',
        'artifact_size' => 33,
        'status' => ProductStatus::Published,
        'published_at' => now(),
    ])->save();

    return $product;
}

/**
 * @return array{private: string, public: string}
 */
function generateRsaKeyPair(): array
{
    $resource = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);

    expect($resource)->not->toBeFalse();

    $privatePem = '';
    openssl_pkey_export($resource, $privatePem);
    $details = openssl_pkey_get_details($resource);

    expect($details)->toBeArray();

    return [
        'private' => $privatePem,
        'public' => (string) $details['key'],
    ];
}

test('SSLCommerz real flow: requires real customer phone, verifies IPN tran_id & amount via validation API, fulfills order, and executes bank_tran_id refund', function () {
    $this->seed(CommerceSeeder::class);

    $admin = User::factory()->admin()->create();
    $seller = User::factory()->seller()->create();
    $buyer = User::factory()->create();
    $product = createBdtProduct($seller, 250000);

    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/sslcommerz', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => ['store_id' => 'shamim_live_store'],
            'secret_config' => ['store_password' => 'ssl_live_secret_pass_999'],
        ])
        ->assertOk();

    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', [
            'flow' => 'direct',
            'product_ids' => [$product->id],
        ])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');

    // Missing phone number MUST fail checkout validation (zero dummy phone fallback).
    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", [
            'gateway_driver' => 'sslcommerz',
            'billing_phone' => '',
        ])
        ->assertUnprocessable();

    $paymentIdempotencyKey = null;
    $paymentIdRef = null;
    $orderNumberRef = null;

    Http::fake([
        'https://securepay.sslcommerz.com/gwprocess/v4/api.php' => Http::response([
            'status' => 'SUCCESS',
            'GatewayPageURL' => 'https://securepay.sslcommerz.com/gwprocess/v4/gw.php?Q=PAY&SESSIONKEY=SSLSESS001',
            'sessionkey' => 'SSLSESS001',
        ], 200),
        'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php*' => function (HttpClientRequest $request) use (&$paymentIdempotencyKey, &$paymentIdRef, &$orderNumberRef) {
            $valId = (string) ($request['val_id'] ?? '');

            if ($valId === 'VAL_WRONG_TRAN') {
                return Http::response([
                    'status' => 'VALID',
                    'tran_id' => 'WRONG_TRAN_ID',
                    'amount' => '2500.00',
                    'currency_type' => 'BDT',
                    'bank_tran_id' => 'BANK_TX_WRONG',
                    'value_a' => (string) $paymentIdRef,
                    'value_b' => (string) $orderNumberRef,
                ], 200);
            }

            if ($valId === 'VAL_TAMPERED_AMT') {
                return Http::response([
                    'status' => 'VALID',
                    'tran_id' => $paymentIdempotencyKey,
                    'amount' => '10.00',
                    'currency_type' => 'BDT',
                    'bank_tran_id' => 'BANK_TX_TAMPERED',
                    'value_a' => (string) $paymentIdRef,
                    'value_b' => (string) $orderNumberRef,
                ], 200);
            }

            return Http::response([
                'status' => 'VALIDATED',
                'tran_id' => $paymentIdempotencyKey,
                'amount' => '2500.00',
                'currency_type' => 'BDT',
                'bank_tran_id' => 'BANK_TX_LIVE_778899',
                'value_a' => (string) $paymentIdRef,
                'value_b' => (string) $orderNumberRef,
            ], 200);
        },
        'https://securepay.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response([
            'status' => 'success',
            'refund_ref_id' => 'SSL_REF_778899',
        ], 200),
    ]);

    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", [
            'gateway_driver' => 'sslcommerz',
            'billing_phone' => '+8801911223344',
        ])
        ->assertOk()
        ->assertJsonPath('redirect_url', 'https://securepay.sslcommerz.com/gwprocess/v4/gw.php?Q=PAY&SESSIONKEY=SSLSESS001');

    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
    $payment = Payment::query()->where('order_id', $order->id)->latest('id')->firstOrFail();
    $paymentIdempotencyKey = $payment->idempotency_key;
    $paymentIdRef = $payment->id;
    $orderNumberRef = $order->order_number;

    Http::assertSent(function (HttpClientRequest $request) use ($payment): bool {
        return $request->url() === 'https://securepay.sslcommerz.com/gwprocess/v4/api.php'
            && $request['cus_phone'] === '+8801911223344'
            && $request['tran_id'] === $payment->idempotency_key
            && $request['total_amount'] === '2500.00'
            && $request['currency'] === 'BDT';
    });

    // 1. Mismatched tran_id rejected (400)
    $this->post(route('webhooks.payments', ['driver' => 'sslcommerz']), [
        'val_id' => 'VAL_WRONG_TRAN',
        'tran_id' => $payment->idempotency_key,
        'status' => 'VALID',
        'value_a' => (string) $payment->id,
        'value_b' => $order->order_number,
    ])->assertStatus(400);

    // 2. Tampered amount rejected (400)
    $this->post(route('webhooks.payments', ['driver' => 'sslcommerz']), [
        'val_id' => 'VAL_TAMPERED_AMT',
        'tran_id' => $payment->idempotency_key,
        'status' => 'VALID',
        'value_a' => (string) $payment->id,
        'value_b' => $order->order_number,
    ])->assertStatus(400);

    // 3. Valid SSLCommerz validation fulfills order
    $this->post(route('webhooks.payments', ['driver' => 'sslcommerz']), [
        'val_id' => 'VAL_LIVE_778899',
        'tran_id' => $payment->idempotency_key,
        'status' => 'VALID',
        'value_a' => (string) $payment->id,
        'value_b' => $order->order_number,
    ])->assertOk();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->refresh()->provider_reference)->toBe('BANK_TX_LIVE_778899')
        ->and($buyer->ownsProduct($product))->toBeTrue();

    // 4. Admin refund calls SSLCommerz refund endpoint with bank_tran_id
    $entitlement = Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $product->id)->firstOrFail();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/orders/{$order->order_number}/refund")
        ->assertOk();

    Http::assertSent(function (HttpClientRequest $request): bool {
        return str_starts_with($request->url(), 'https://securepay.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php')
            && $request['bank_tran_id'] === 'BANK_TX_LIVE_778899'
            && $request['refund_amount'] === '2500.00';
    });

    expect($order->refresh()->status)->toBe(OrderStatus::Refunded);
    $this->actingAs($buyer)->get(route('downloads.show', $entitlement))->assertForbidden();
});

test('bKash Tokenized Checkout real flow: grants token, creates checkout, executes server-side on GET callback, rejects tampered amount, and refunds with paymentID + trxID', function () {
    $this->seed(CommerceSeeder::class);

    $admin = User::factory()->admin()->create();
    $seller = User::factory()->seller()->create();
    $buyer = User::factory()->create();
    $product = createBdtProduct($seller, 150000);

    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/bkash', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => ['app_key' => 'bkash_live_app_key', 'username' => 'bkash_merchant_user'],
            'secret_config' => ['app_secret' => 'bkash_live_app_secret', 'password' => 'bkash_live_password'],
        ])
        ->assertOk();

    Http::fake([
        'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout/token/grant' => Http::response([
            'id_token' => 'bkash_live_bearer_token_123',
            'token_type' => 'Bearer',
        ], 200),
        'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout/create' => Http::response([
            'paymentID' => 'TR0011BKASH9988',
            'bkashURL' => 'https://shop.bkash.com/pay/TR0011BKASH9988',
            'statusCode' => '0000',
        ], 200),
        'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout/execute' => Http::sequence()
            ->push([
                'paymentID' => 'TR0011BKASH9988',
                'trxID' => 'TRX_TAMPERED_01',
                'transactionStatus' => 'Completed',
                'amount' => '15.00',
                'currency' => 'BDT',
            ], 200)
            ->push([
                'paymentID' => 'TR0011BKASH9988',
                'trxID' => 'TRX8899BKASHLIVE',
                'transactionStatus' => 'Completed',
                'amount' => '1500.00',
                'currency' => 'BDT',
            ], 200),
        'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout/payment/refund' => Http::response([
            'transactionStatus' => 'Completed',
            'refundTrxID' => 'REF8899BKASH',
        ], 200),
    ]);

    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', ['flow' => 'direct', 'product_ids' => [$product->id]])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');

    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", ['gateway_driver' => 'bkash'])
        ->assertOk()
        ->assertJsonPath('redirect_url', 'https://shop.bkash.com/pay/TR0011BKASH9988');

    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
    $payment = Payment::query()->where('order_id', $order->id)->latest('id')->firstOrFail();

    expect($payment->provider_reference)->toBe('TR0011BKASH9988')
        ->and($payment->meta['bkash_payment_id'] ?? null)->toBe('TR0011BKASH9988');

    // 1. Tampered execute amount MUST NOT fulfill the order
    $this->actingAs($buyer)
        ->get(route('payments.callback', [
            'driver' => 'bkash',
            'paymentID' => 'TR0011BKASH9988',
            'status' => 'success',
            'payment_id' => $payment->id,
        ]))
        ->assertRedirect(route('checkout.order', $order));

    expect($order->refresh()->status)->toBe(OrderStatus::Pending);

    // 2. Valid execute response fulfills order
    $this->actingAs($buyer)
        ->get(route('payments.callback', [
            'driver' => 'bkash',
            'paymentID' => 'TR0011BKASH9988',
            'status' => 'success',
            'payment_id' => $payment->id,
        ]))
        ->assertRedirect(route('orders.invoice', $order));

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->refresh()->provider_reference)->toBe('TRX8899BKASHLIVE')
        ->and($buyer->ownsProduct($product))->toBeTrue();

    // 3. Admin refund calls bKash /payment/refund
    $entitlement = Entitlement::query()->where('user_id', $buyer->id)->where('product_id', $product->id)->firstOrFail();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/orders/{$order->order_number}/refund")
        ->assertOk();

    Http::assertSent(function (HttpClientRequest $request): bool {
        return $request->url() === 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout/payment/refund'
            && $request['paymentID'] === 'TR0011BKASH9988'
            && $request['trxID'] === 'TRX8899BKASHLIVE'
            && $request['amount'] === '1500.00';
    });

    expect($order->refresh()->status)->toBe(OrderStatus::Refunded);
    $this->actingAs($buyer)->get(route('downloads.show', $entitlement))->assertForbidden();
});

test('Nagad real OpenSSL RSA-SHA256 flow: validates PEM keys, performs mutual RSA encrypt/decrypt/sign/verify handshake, and verifies settlement callback', function () {
    $this->seed(CommerceSeeder::class);

    $admin = User::factory()->admin()->create();
    $seller = User::factory()->seller()->create();
    $buyer = User::factory()->create();
    $product = createBdtProduct($seller, 180000);

    $merchantKeys = generateRsaKeyPair();
    $nagadKeys = generateRsaKeyPair();

    // Invalid PEM keys rejected
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/nagad', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => ['merchant_id' => '683002007104225', 'merchant_number' => '01911000222'],
            'secret_config' => ['merchant_private_key' => 'not-a-valid-pem', 'nagad_public_key' => 'not-a-valid-pub'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_enabled');

    // Valid RSA-2048 PEM keys pass
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/nagad', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => ['merchant_id' => '683002007104225', 'merchant_number' => '01911000222'],
            'secret_config' => [
                'merchant_private_key' => $merchantKeys['private'],
                'nagad_public_key' => $nagadKeys['public'],
            ],
        ])
        ->assertOk();

    $nagadPrivateKey = openssl_pkey_get_private($nagadKeys['private']);
    $merchantPublicKey = openssl_pkey_get_public($merchantKeys['public']);

    Http::fake([
        'https://api.mynagad.com/api/dfs/check-out/initialize/*' => function (HttpClientRequest $request) use ($nagadPrivateKey, $merchantPublicKey) {
            $decrypted = '';
            $okDecrypt = openssl_private_decrypt(base64_decode((string) $request['sensitiveData'], true), $decrypted, $nagadPrivateKey, OPENSSL_PKCS1_PADDING);
            $okVerify = openssl_verify($decrypted, base64_decode((string) $request['signature'], true), $merchantPublicKey, OPENSSL_ALGO_SHA256);

            expect($okDecrypt)->toBeTrue()->and($okVerify)->toBe(1);

            $respPlain = json_encode([
                'paymentReferenceId' => 'NAGAD_REF_RSA_001',
                'challenge' => 'server_challenge_token_xyz',
            ], JSON_THROW_ON_ERROR);

            $respCipher = '';
            $respSig = '';
            openssl_public_encrypt($respPlain, $respCipher, $merchantPublicKey, OPENSSL_PKCS1_PADDING);
            openssl_sign($respPlain, $respSig, $nagadPrivateKey, OPENSSL_ALGO_SHA256);

            return Http::response([
                'sensitiveData' => base64_encode($respCipher),
                'signature' => base64_encode($respSig),
            ], 200);
        },
        'https://api.mynagad.com/api/dfs/check-out/complete/NAGAD_REF_RSA_001' => function (HttpClientRequest $request) use ($nagadPrivateKey, $merchantPublicKey) {
            $decrypted = '';
            $okDecrypt = openssl_private_decrypt(base64_decode((string) $request['sensitiveData'], true), $decrypted, $nagadPrivateKey, OPENSSL_PKCS1_PADDING);
            $okVerify = openssl_verify($decrypted, base64_decode((string) $request['signature'], true), $merchantPublicKey, OPENSSL_ALGO_SHA256);

            expect($okDecrypt)->toBeTrue()->and($okVerify)->toBe(1);

            $decoded = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);
            expect($decoded['amount'])->toBe('1800.00')->and($decoded['currencyCode'])->toBe('050');

            return Http::response([
                'status' => 'Success',
                'callBackUrl' => 'https://api.mynagad.com/checkout/NAGAD_REF_RSA_001',
            ], 200);
        },
    ]);

    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', ['flow' => 'direct', 'product_ids' => [$product->id]])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');

    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", ['gateway_driver' => 'nagad'])
        ->assertOk()
        ->assertJsonPath('redirect_url', 'https://api.mynagad.com/checkout/NAGAD_REF_RSA_001');

    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
    $payment = Payment::query()->where('order_id', $order->id)->latest('id')->firstOrFail();

    Http::fake([
        'https://api.mynagad.com/api/dfs/verify/payment/NAGAD_REF_WRONG' => Http::response([
            'status' => 'Success',
            'orderId' => 'ORD-OTHER-99999',
            'amount' => '1800.00',
            'issuerPaymentRefNo' => 'NAGAD_ISSUER_WRONG',
        ], 200),
        'https://api.mynagad.com/api/dfs/verify/payment/NAGAD_REF_RSA_001' => Http::response([
            'status' => 'Success',
            'orderId' => $order->order_number,
            'amount' => '1800.00',
            'issuerPaymentRefNo' => 'NAGAD_ISSUER_LIVE_555',
        ], 200),
    ]);

    $this->actingAs($buyer)
        ->get(route('payments.callback', [
            'driver' => 'nagad',
            'payment_ref_id' => 'NAGAD_REF_WRONG',
            'status' => 'Success',
            'payment_id' => $payment->id,
        ]))
        ->assertRedirect(route('dashboard.orders'));

    expect($order->refresh()->status)->toBe(OrderStatus::Pending);

    $this->actingAs($buyer)
        ->get(route('payments.callback', [
            'driver' => 'nagad',
            'payment_ref_id' => 'NAGAD_REF_RSA_001',
            'status' => 'Success',
            'payment_id' => $payment->id,
        ]))
        ->assertRedirect(route('orders.invoice', $order));

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->provider_reference)->toBe('NAGAD_ISSUER_LIVE_555')
        ->and($buyer->ownsProduct($product))->toBeTrue();
});

test('Stripe charge.refunded webhook revokes customer license atomically and Nagad rejects forged RSA response signature', function () {
    $this->seed(CommerceSeeder::class);
    $webhookSecret = 'whsec_live_refund_webhook_009';

    $stripe = PaymentGateway::query()->where('driver', 'stripe')->firstOrFail();
    $stripe->forceFill([
        'is_enabled' => true,
        'mode' => 'live',
        'public_config' => ['publishable_key' => 'pk_live_refund_hook'],
        'secret_config' => ['secret_key' => 'sk_live_refund_hook', 'webhook_secret' => $webhookSecret],
    ])->save();

    $buyer = User::factory()->create();
    $product = Product::query()->where('slug', 'querybudget-ci-guard')->firstOrFail();

    Http::fake([
        'https://api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_live_hook_refund_009',
            'url' => 'https://checkout.stripe.com/c/pay/cs_live_hook_refund_009',
        ], 200),
    ]);

    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', ['flow' => 'direct', 'product_ids' => [$product->id]])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');
    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", ['gateway_driver' => 'stripe'])
        ->assertOk();

    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
    $payment = Payment::query()->where('order_id', $order->id)->latest('id')->firstOrFail();

    $ts = time();
    $paidPayload = json_encode([
        'id' => 'evt_paid_009',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_live_hook_refund_009',
                'payment_intent' => 'pi_live_hook_009',
                'payment_status' => 'paid',
                'amount_total' => $payment->amount_cents,
                'currency' => strtolower($payment->currency),
                'client_reference_id' => $order->order_number,
                'metadata' => ['payment_id' => (string) $payment->id],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1=".hash_hmac('sha256', $ts.'.'.$paidPayload, $webhookSecret)],
        $paidPayload,
    )->assertOk();

    expect($buyer->ownsProduct($product))->toBeTrue();

    $refundPayload = json_encode([
        'id' => 'evt_refunded_009',
        'type' => 'charge.refunded',
        'data' => [
            'object' => [
                'id' => 'ch_live_hook_009',
                'payment_intent' => 'pi_live_hook_009',
                'amount_refunded' => $payment->amount_cents,
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $this->call(
        'POST',
        route('webhooks.payments', ['driver' => 'stripe']),
        [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1=".hash_hmac('sha256', $ts.'.'.$refundPayload, $webhookSecret)],
        $refundPayload,
    )->assertOk();

    expect($order->refresh()->status)->toBe(OrderStatus::Refunded)
        ->and($buyer->ownsProduct($product))->toBeFalse();

    // Nagad MITM forged RSA signature rejected
    $seller = User::factory()->seller()->create();
    $bdtProduct = createBdtProduct($seller, 99000);
    $merchantKeys = generateRsaKeyPair();
    $nagadKeys = generateRsaKeyPair();
    $attackerKeys = generateRsaKeyPair();

    $nagad = PaymentGateway::query()->where('driver', 'nagad')->firstOrFail();
    $nagad->forceFill([
        'is_enabled' => true,
        'mode' => 'live',
        'public_config' => ['merchant_id' => '683002007104225', 'merchant_number' => '01911000222'],
        'secret_config' => ['merchant_private_key' => $merchantKeys['private'], 'nagad_public_key' => $nagadKeys['public']],
    ])->save();

    $merchantPublicKey = openssl_pkey_get_public($merchantKeys['public']);
    $attackerPrivateKey = openssl_pkey_get_private($attackerKeys['private']);

    Http::fake([
        'https://api.mynagad.com/api/dfs/check-out/initialize/*' => function () use ($merchantPublicKey, $attackerPrivateKey) {
            $respPlain = json_encode(['paymentReferenceId' => 'NAGAD_MITM_REF', 'challenge' => 'forged'], JSON_THROW_ON_ERROR);
            $respCipher = '';
            $forgedSig = '';
            openssl_public_encrypt($respPlain, $respCipher, $merchantPublicKey, OPENSSL_PKCS1_PADDING);
            openssl_sign($respPlain, $forgedSig, $attackerPrivateKey, OPENSSL_ALGO_SHA256);

            return Http::response([
                'sensitiveData' => base64_encode($respCipher),
                'signature' => base64_encode($forgedSig),
            ], 200);
        },
    ]);

    $nagadOrderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', ['flow' => 'direct', 'product_ids' => [$bdtProduct->id]])
        ->assertCreated();

    $this->actingAs($buyer)
        ->postJson('/api/v1/orders/'.$nagadOrderRes->json('order.order_number').'/pay', ['gateway_driver' => 'nagad'])
        ->assertUnprocessable();

    $failedPayment = Payment::query()->where('gateway_driver', 'nagad')->latest('id')->firstOrFail();

    expect($failedPayment->status)->toBe(PaymentStatus::Failed)
        ->and($failedPayment->failure_reason)->toContain('RSA signature verification');
});

test('bKash cancel callback with valid cb_sig marks payment cancelled without calling execute', function () {
    $this->seed(CommerceSeeder::class);

    $buyer = User::factory()->create();
    $product = Product::query()->where('slug', 'querybudget-ci-guard')->firstOrFail();

    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', ['flow' => 'direct', 'product_ids' => [$product->id]])
        ->assertCreated();

    $order = Order::query()->where('order_number', $orderRes->json('order.order_number'))->firstOrFail();

    $bkash = PaymentGateway::query()->where('driver', 'bkash')->firstOrFail();
    $bkash->forceFill([
        'is_enabled' => true,
        'mode' => 'live',
        'public_config' => ['app_key' => 'k', 'username' => 'u'],
        'secret_config' => ['app_secret' => 's', 'password' => 'p'],
    ])->save();

    $bkashPayment = new Payment;
    $bkashPayment->forceFill([
        'order_id' => $order->id,
        'gateway_driver' => 'bkash',
        'mode' => 'live',
        'status' => PaymentStatus::Initiated,
        'amount_cents' => $order->total_cents,
        'currency' => 'BDT',
        'idempotency_key' => 'pay_bkash_cancel_010',
        'provider_reference' => 'TR_CANCEL_010',
    ])->save();

    Http::fake();
    $bkashSig = app(BkashDriver::class)->callbackSignature($bkashPayment);

    $this->actingAs($buyer)
        ->get(route('payments.callback', [
            'driver' => 'bkash',
            'paymentID' => 'TR_CANCEL_010',
            'status' => 'cancel',
            'cb_sig' => $bkashSig,
        ]))
        ->assertRedirect(route('checkout.order', $order));

    expect($bkashPayment->refresh()->status)->toBe(PaymentStatus::Cancelled);
    Http::assertNotSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), 'checkout/execute'));
});
