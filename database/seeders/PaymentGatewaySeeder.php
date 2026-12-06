<?php

namespace Database\Seeders;

use App\Models\PaymentGateway;
use Illuminate\Database\Seeder;

/**
 * Production-safe seeder registering the 5 real payment gateway profiles.
 *
 * Every gateway starts strictly disabled with empty credentials and live mode
 * defaults. No simulator gateway, dummy bank details, or placeholder secrets
 * are ever seeded — each gateway can only be enabled after an administrator
 * saves real credentials that pass its driver's readiness checks.
 */
class PaymentGatewaySeeder extends Seeder
{
    public function run(): void
    {
        // Ensure no legacy simulator gateway row remains if upgrading an older database.
        PaymentGateway::query()->where('driver', 'sandbox')->delete();

        $gateways = [
            [
                'driver' => 'stripe',
                'display_name' => 'Stripe Checkout',
                'description' => 'Global credit & debit cards, Apple Pay, and Google Pay via Stripe Checkout Sessions with HMAC-SHA256 webhook verification.',
                'is_enabled' => false,
                'mode' => 'live',
                'supported_currencies' => ['USD', 'EUR', 'GBP'],
                'public_config' => [
                    'publishable_key' => '',
                ],
                'sort_order' => 10,
            ],
            [
                'driver' => 'sslcommerz',
                'display_name' => 'SSLCommerz',
                'description' => 'Bangladesh cards, mobile banking, and internet banking gateway with server-side validation API.',
                'is_enabled' => false,
                'mode' => 'live',
                'supported_currencies' => ['BDT', 'USD'],
                'public_config' => [
                    'store_id' => '',
                ],
                'sort_order' => 20,
            ],
            [
                'driver' => 'bkash',
                'display_name' => 'bKash Tokenized Checkout',
                'description' => 'Direct bKash tokenized wallet checkout with server-side execution and transaction verification.',
                'is_enabled' => false,
                'mode' => 'live',
                'supported_currencies' => ['BDT'],
                'public_config' => [
                    'app_key' => '',
                    'username' => '',
                ],
                'sort_order' => 30,
            ],
            [
                'driver' => 'nagad',
                'display_name' => 'Nagad Checkout',
                'description' => 'Nagad merchant checkout supporting instant BDT settlements with OpenSSL RSA-SHA256 cryptographic verification.',
                'is_enabled' => false,
                'mode' => 'live',
                'supported_currencies' => ['BDT'],
                'public_config' => [
                    'merchant_id' => '',
                    'merchant_number' => '',
                ],
                'sort_order' => 40,
            ],
            [
                'driver' => 'manual',
                'display_name' => 'Bank Transfer / Manual MFS',
                'description' => 'Direct bank wire, bKash, or Nagad transfer verified manually by an administrator using the customer transaction reference ID.',
                'is_enabled' => false,
                'mode' => 'live',
                'supported_currencies' => ['USD', 'BDT', 'EUR'],
                'public_config' => [
                    'instructions' => '',
                ],
                'sort_order' => 50,
            ],
        ];

        foreach ($gateways as $item) {
            if (PaymentGateway::query()->where('driver', $item['driver'])->exists()) {
                continue;
            }

            $gateway = new PaymentGateway;
            $gateway->forceFill($item)->save();
        }
    }
}
