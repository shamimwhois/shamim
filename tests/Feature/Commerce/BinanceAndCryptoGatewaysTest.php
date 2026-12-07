<?php

declare(strict_types=1);

use App\Enums\LicenseType;
use App\Enums\OrderStatus;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Database\Seeders\CommerceSeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function createUsdDigitalProduct(User $seller, int $priceCents = 4900): Product
{
    $category = ProductCategory::query()->firstOrFail();
    $artifactPath = 'products/crypto-kit-v1.0.0.txt';
    Storage::disk('local')->put($artifactPath, 'Real USD digital release package for Binance & Crypto tests.');

    $product = new Product;
    $product->forceFill([
        'user_id' => $seller->id,
        'product_category_id' => $category->id,
        'name' => 'Multi-Chain Billing Starter',
        'slug' => 'multi-chain-billing-'.uniqid(),
        'tagline' => 'Zero-simulation Binance Pay & Crypto checkout pack.',
        'description' => 'Production package for Binance Pay & Crypto payment tests.',
        'description_html' => '<p>Production package for Binance Pay &amp; Crypto payment tests.</p>',
        'pricing_model' => PricingModel::OneTime,
        'price_cents' => $priceCents,
        'currency' => 'USD',
        'license_type' => LicenseType::Commercial,
        'version' => '1.0.0',
        'artifact_disk' => 'local',
        'artifact_path' => $artifactPath,
        'artifact_name' => 'crypto-kit-v1.0.0.txt',
        'artifact_size' => 60,
        'status' => ProductStatus::Published,
        'published_at' => now(),
    ])->save();

    return $product;
}

/**
 * @return array{private: string, public: string}
 */
function generateBinanceRsaKeys(): array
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

test('Binance Pay and Crypto gateways seed disabled and enforce strict readiness validation', function (): void {
    $this->seed(CommerceSeeder::class);

    $admin = User::factory()->admin()->create();

    expect(PaymentGateway::query()->whereIn('driver', ['binance', 'crypto'])->count())->toBe(2);
    expect(PaymentGateway::query()->where('driver', 'binance')->value('is_enabled'))->toBeFalsy();
    expect(PaymentGateway::query()->where('driver', 'crypto')->value('is_enabled'))->toBeFalsy();

    // Enabling Binance Pay without API credentials MUST fail 422
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/binance', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => ['merchant_id' => 'M12345'],
            'secret_config' => ['api_key' => 'short', 'api_secret' => 'short'],
        ])
        ->assertUnprocessable();

    // Enabling Binance Pay with invalid PEM MUST fail 422
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/binance', [
            'is_enabled' => true,
            'mode' => 'live',
            'secret_config' => [
                'api_key' => 'binance_api_key_live_1234567890',
                'api_secret' => 'binance_api_secret_live_1234567890',
                'webhook_public_key' => 'NOT-A-VALID-PEM',
            ],
        ])
        ->assertUnprocessable();

    // Enabling Crypto gateway without IPN secret MUST fail 422
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/crypto', [
            'is_enabled' => true,
            'mode' => 'live',
            'secret_config' => ['api_key' => 'nowpayments_live_key_1234567890'],
        ])
        ->assertUnprocessable();
});

test('Binance Pay real flow: HMAC-SHA512 initiation, RSA-SHA256 webhook verification, fulfillment, replay protection, and refund', function (): void {
    $this->seed(CommerceSeeder::class);

    $admin = User::factory()->admin()->create();
    $seller = User::factory()->seller()->create();
    $buyer = User::factory()->create();
    $product = createUsdDigitalProduct($seller, 4900);
    $keys = generateBinanceRsaKeys();

    $apiKey = 'binance_cert_sn_live_9876543210';
    $apiSecret = 'binance_hmac_secret_live_abcdef1234567890';

    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/binance', [
            'is_enabled' => true,
            'mode' => 'live',
            'public_config' => [
                'merchant_id' => '99887766',
                'supported_assets' => 'USDT,USDC,BNB,BTC',
            ],
            'secret_config' => [
                'api_key' => $apiKey,
                'api_secret' => $apiSecret,
                'webhook_public_key' => $keys['public'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('gateway.is_ready', true)
        ->assertJsonPath('gateway.secret_status.api_key', true)
        ->assertJsonPath('gateway.secret_status.api_secret', true)
        ->assertJsonPath('gateway.secret_status.webhook_public_key', true);

    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', [
            'flow' => 'direct',
            'product_ids' => [$product->id],
        ])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');

    $capturedTradeNo = null;
    $capturedPassThrough = null;

    Http::fake([
        'https://bpay.binanceapi.com/binancepay/openapi/v3/order' => function (HttpClientRequest $request) use ($apiKey, $apiSecret, &$capturedTradeNo, &$capturedPassThrough) {
            $ts = $request->header('BinancePay-Timestamp')[0] ?? '';
            $nonce = $request->header('BinancePay-Nonce')[0] ?? '';
            $sn = $request->header('BinancePay-Certificate-SN')[0] ?? '';
            $sig = $request->header('BinancePay-Signature')[0] ?? '';
            $raw = $request->body();

            expect($sn)->toBe($apiKey);
            expect($sig)->toBe(strtoupper(hash_hmac('sha512', "{$ts}\n{$nonce}\n{$raw}\n", $apiSecret)));

            $decoded = json_decode($raw, true);
            $capturedTradeNo = $decoded['merchantTradeNo'] ?? null;
            $capturedPassThrough = $decoded['passThroughInfo'] ?? null;

            return Http::response([
                'status' => 'SUCCESS',
                'code' => '000000',
                'data' => [
                    'prepayId' => 'BP_PREPAY_9001',
                    'universalUrl' => 'https://app.binance.com/payment/secpay?prepayId=BP_PREPAY_9001',
                    'checkoutUrl' => 'https://pay.binance.com/en/checkout/BP_PREPAY_9001',
                    'qrcodeLink' => 'https://public.bnbstatic.com/qr/BP_PREPAY_9001.png',
                ],
            ], 200);
        },
        'https://bpay.binanceapi.com/binancepay/openapi/order/refund' => function (HttpClientRequest $request) use ($apiSecret) {
            $ts = $request->header('BinancePay-Timestamp')[0] ?? '';
            $nonce = $request->header('BinancePay-Nonce')[0] ?? '';
            $sig = $request->header('BinancePay-Signature')[0] ?? '';
            $raw = $request->body();

            expect($sig)->toBe(strtoupper(hash_hmac('sha512', "{$ts}\n{$nonce}\n{$raw}\n", $apiSecret)));

            return Http::response([
                'status' => 'SUCCESS',
                'code' => '000000',
                'data' => [
                    'refundId' => 'BP_REFUND_555',
                    'refundStatus' => 'REFUND_SUCCESS',
                ],
            ], 200);
        },
    ]);

    $payRes = $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", [
            'gateway_driver' => 'binance',
        ])
        ->assertOk()
        ->assertJsonPath('redirect_url', 'https://app.binance.com/payment/secpay?prepayId=BP_PREPAY_9001');

    expect($capturedTradeNo)->not->toBeNull();
    expect($capturedPassThrough)->not->toBeNull();

    $webhookEnvelope = [
        'bizType' => 'PAY',
        'bizIdStr' => 'BP_EVENT_77001',
        'bizStatus' => 'PAY_SUCCESS',
        'data' => json_encode([
            'merchantTradeNo' => $capturedTradeNo,
            'prepayId' => 'BP_PREPAY_9001',
            'transactionId' => 'BP_TXN_991122',
            'currency' => 'USDT',
            'orderAmount' => '49.00',
            'passThroughInfo' => $capturedPassThrough,
        ], JSON_UNESCAPED_SLASHES),
    ];

    $rawWebhook = (string) json_encode($webhookEnvelope, JSON_UNESCAPED_SLASHES);
    $tsMs = (string) (time() * 1000);
    $nonce = 'AbCdEfGhIjKlMnOpQrStUvWxYz123456';

    // Forged signature MUST be rejected 400
    $this->call('POST', '/webhooks/payments/binance', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_BINANCEPAY_TIMESTAMP' => $tsMs,
        'HTTP_BINANCEPAY_NONCE' => $nonce,
        'HTTP_BINANCEPAY_SIGNATURE' => base64_encode('forged-signature'),
    ], $rawWebhook)->assertStatus(400);

    // Valid RSA-SHA256 signed webhook fulfills order and returns Binance returnCode=SUCCESS
    $binarySig = '';
    openssl_sign("{$tsMs}\n{$nonce}\n{$rawWebhook}\n", $binarySig, $keys['private'], OPENSSL_ALGO_SHA256);

    $this->call('POST', '/webhooks/payments/binance', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_BINANCEPAY_TIMESTAMP' => $tsMs,
        'HTTP_BINANCEPAY_NONCE' => $nonce,
        'HTTP_BINANCEPAY_SIGNATURE' => base64_encode($binarySig),
    ], $rawWebhook)
        ->assertOk()
        ->assertJsonPath('returnCode', 'SUCCESS')
        ->assertJsonPath('status', 'ok');

    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Paid);
    expect(Entitlement::query()->where('order_id', $order->id)->active()->count())->toBe(1);

    // Duplicate replay ignored cleanly
    $this->call('POST', '/webhooks/payments/binance', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_BINANCEPAY_TIMESTAMP' => $tsMs,
        'HTTP_BINANCEPAY_NONCE' => $nonce,
        'HTTP_BINANCEPAY_SIGNATURE' => base64_encode($binarySig),
    ], $rawWebhook)
        ->assertOk()
        ->assertJsonPath('returnCode', 'SUCCESS')
        ->assertJsonPath('status', 'duplicate_ignored');

    // Admin executes real Binance Pay refund & revokes entitlement
    $this->actingAs($admin)
        ->postJson("/api/v1/admin/orders/{$orderNumber}/refund", [
            'reason' => 'Customer requested refund via Binance Pay',
        ])
        ->assertOk();

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Refunded);
    expect(Entitlement::query()->where('order_id', $order->id)->active()->count())->toBe(0);
});

test('Crypto Multi-Chain gateway real flow: NOWPayments invoice, canonical HMAC-SHA512 IPN verification, partial-pay guard, and fulfillment', function (): void {
    $this->seed(CommerceSeeder::class);

    $admin = User::factory()->admin()->create();
    $seller = User::factory()->seller()->create();
    $buyer = User::factory()->create();
    $product = createUsdDigitalProduct($seller, 7900);

    $apiKey = 'np_sandbox_api_key_99887766';
    $ipnSecret = 'np_sandbox_ipn_secret_11223344';

    $this->actingAs($admin)
        ->putJson('/api/v1/admin/payments/crypto', [
            'is_enabled' => true,
            'mode' => 'sandbox',
            'public_config' => [
                'provider_name' => 'NOWPayments',
                'accepted_coins' => 'usdttrc20,btc,eth,sol',
                'default_coin' => '',
            ],
            'secret_config' => [
                'api_key' => $apiKey,
                'ipn_secret' => $ipnSecret,
            ],
        ])
        ->assertOk()
        ->assertJsonPath('gateway.is_ready', true);

    // Public checkout gateway list exposes accepted coins
    $this->getJson('/api/v1/gateways?currency=USD')
        ->assertOk()
        ->assertJsonPath('gateways.0.driver', 'crypto')
        ->assertJsonPath('gateways.0.accepted_coins.0', 'usdttrc20');

    $orderRes = $this->actingAs($buyer)
        ->postJson('/api/v1/orders', [
            'flow' => 'direct',
            'product_ids' => [$product->id],
        ])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');
    $capturedOrderId = null;

    Http::fake([
        'https://api-sandbox.nowpayments.io/v1/invoice' => function (HttpClientRequest $request) use ($apiKey, &$capturedOrderId) {
            expect($request->header('x-api-key')[0] ?? '')->toBe($apiKey);
            $data = $request->data();
            expect($data['pay_currency'] ?? null)->toBe('usdttrc20');
            expect((float) ($data['price_amount'] ?? 0))->toBe(79.0);
            $capturedOrderId = (string) ($data['order_id'] ?? '');

            return Http::response([
                'id' => 'NP_INV_88123',
                'invoice_url' => 'https://nowpayments.io/payment/?iid=NP_INV_88123',
            ], 200);
        },
    ]);

    $this->actingAs($buyer)
        ->postJson("/api/v1/orders/{$orderNumber}/pay", [
            'gateway_driver' => 'crypto',
            'crypto_currency' => 'usdttrc20',
        ])
        ->assertOk()
        ->assertJsonPath('redirect_url', 'https://nowpayments.io/payment/?iid=NP_INV_88123');

    $signIpn = static function (array $payload, string $secret): string {
        ksort($payload);
        $canonical = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash_hmac('sha512', $canonical, $secret);
    };

    // Unsorted JSON payload with partially_paid MUST be verified & safely ignored (never fulfill partial pay)
    $partialPayload = [
        'payment_status' => 'partially_paid',
        'payment_id' => 505001,
        'invoice_id' => 'NP_INV_88123',
        'order_id' => $capturedOrderId,
        'price_amount' => 79.00,
        'price_currency' => 'usd',
        'pay_currency' => 'usdttrc20',
        'actually_paid' => 15.00,
    ];
    $partialSig = $signIpn($partialPayload, $ipnSecret);

    $this->call('POST', '/webhooks/payments/crypto', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_NOWPAYMENTS_SIG' => $partialSig,
    ], (string) json_encode($partialPayload))
        ->assertOk()
        ->assertJsonPath('status', 'ignored');

    expect(Order::query()->where('order_number', $orderNumber)->firstOrFail()->status)
        ->not->toBe(OrderStatus::Paid);

    // Tampered HMAC signature MUST be rejected 400
    $finishedPayload = [
        'payment_status' => 'finished',
        'payment_id' => 505002,
        'invoice_id' => 'NP_INV_88123',
        'order_id' => $capturedOrderId,
        'price_amount' => 79.00,
        'price_currency' => 'usd',
        'pay_currency' => 'usdttrc20',
        'pay_amount' => 79.05,
        'actually_paid' => 79.05,
    ];

    $this->call('POST', '/webhooks/payments/crypto', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_NOWPAYMENTS_SIG' => 'deadbeef_invalid_sig',
    ], (string) json_encode($finishedPayload))
        ->assertStatus(400);

    // Legitimate HMAC-SHA512 signed `finished` IPN fulfills order & issues license
    $finishedSig = $signIpn($finishedPayload, $ipnSecret);
    $this->call('POST', '/webhooks/payments/crypto', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_NOWPAYMENTS_SIG' => $finishedSig,
    ], (string) json_encode($finishedPayload))
        ->assertOk()
        ->assertJsonPath('status', 'ok');

    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Paid);
    expect(Entitlement::query()->where('order_id', $order->id)->active()->count())->toBe(1);

    // On-chain crypto API refund must honestly report irreversibility (zero fake refund simulation)
    $this->actingAs($admin)
        ->postJson("/api/v1/admin/orders/{$orderNumber}/refund", [
            'reason' => 'Test refund',
        ])
        ->assertUnprocessable();
});
