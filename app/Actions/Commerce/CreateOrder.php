<?php

namespace App\Actions\Commerce;

use App\Enums\OrderStatus;
use App\Enums\PurchaseFlow;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrder
{
    public function __construct(
        private readonly SiteSettings $settings,
        private readonly FulfillOrder $fulfillOrder,
    ) {}

    /**
     * Create an order and locked invoice snapshot from one or more published products.
     *
     * @param  Collection<int, Product>  $products
     * @param  array{billing_name?: string, billing_email?: string, billing_company?: string|null, billing_address?: string|null, notes?: string|null}  $billing
     */
    public function handle(
        User $buyer,
        Collection $products,
        PurchaseFlow $flow,
        array $billing = [],
        bool $clearCart = false,
    ): Order {
        $rateKey = 'commerce:create-order:'.$buyer->id;

        if (RateLimiter::tooManyAttempts($rateKey, 15)) {
            throw ValidationException::withMessages([
                'products' => __('Too many orders created recently. Please wait a moment and try again.'),
            ]);
        }

        $publishedProducts = $products
            ->unique('id')
            ->filter(fn (Product $product): bool => $product->isPublished())
            ->values();

        if ($publishedProducts->isEmpty()) {
            throw ValidationException::withMessages([
                'products' => __('No published packages were selected for checkout.'),
            ]);
        }

        // Prevent duplicate purchases of packages the buyer already actively owns.
        $alreadyOwned = $buyer->entitlements()
            ->active()
            ->whereIn('product_id', $publishedProducts->pluck('id'))
            ->pluck('product_id')
            ->all();

        $eligibleProducts = $publishedProducts
            ->reject(fn (Product $product): bool => in_array($product->id, $alreadyOwned, true))
            ->values();

        if ($eligibleProducts->isEmpty()) {
            throw ValidationException::withMessages([
                'products' => __('You already own every selected package. Access your downloads in your account library.'),
            ]);
        }

        // C1: Enforce strict single-currency orders across all paid items (never sum mixed currencies).
        $paidProducts = $eligibleProducts->reject(fn (Product $p): bool => $p->isFree())->values();
        $paidCurrencies = $paidProducts
            ->pluck('currency')
            ->map(fn (string $c): string => strtoupper(trim($c)))
            ->unique()
            ->values();

        if ($paidCurrencies->count() > 1) {
            throw ValidationException::withMessages([
                'products' => __('Cannot combine packages priced in different currencies (:currencies) into one order. Please check out each currency separately.', [
                    'currencies' => $paidCurrencies->implode(', '),
                ]),
            ]);
        }

        $firstCurrency = trim($eligibleProducts->first()->currency);
        $currency = $paidCurrencies->count() === 1
            ? (string) $paidCurrencies->first()
            : strtoupper($firstCurrency !== '' ? $firstCurrency : $this->settings->defaultCurrency());

        $eligibleProducts = new \Illuminate\Database\Eloquent\Collection($eligibleProducts->all());
        $eligibleProducts->load('seller:id,name,role');

        $taxRateBps = $this->settings->taxRateBps();

        RateLimiter::hit($rateKey, 60);

        return DB::transaction(function () use ($buyer, $eligibleProducts, $flow, $billing, $clearCart, $currency, $taxRateBps): Order {
            $subtotalCents = 0;
            $commissionTotalCents = 0;
            $preparedItems = [];

            foreach ($eligibleProducts as $product) {
                $unitCents = $product->isFree() ? 0 : $product->price_cents;
                $lineTotal = $unitCents;
                $commissionPercent = $product->seller->plan()->commissionPercent() ?? 0.0;
                $commissionRateBps = (int) round($commissionPercent * 100);
                $commissionCents = (int) round(($lineTotal * $commissionRateBps) / 10000);
                $sellerNetCents = max(0, $lineTotal - $commissionCents);

                $subtotalCents += $lineTotal;
                $commissionTotalCents += $commissionCents;

                $preparedItems[] = [
                    'product' => $product,
                    'unit_price_cents' => $unitCents,
                    'line_total_cents' => $lineTotal,
                    'commission_rate_bps' => $commissionRateBps,
                    'commission_cents' => $commissionCents,
                    'seller_net_cents' => $sellerNetCents,
                ];
            }

            $taxCents = $subtotalCents > 0 ? (int) round(($subtotalCents * $taxRateBps) / 10000) : 0;
            $totalCents = $subtotalCents + $taxCents;

            $effectiveFlow = $totalCents === 0 ? PurchaseFlow::Free : $flow;
            $year = now()->format('Y');
            $tmpToken = Str::upper(Str::random(12));

            // Insert first to receive the DB-authoritative auto-increment primary key
            // (PostgreSQL/MySQL/SQLite safe, race-free sequential invoice numbering).
            $order = new Order;
            $order->forceFill([
                'order_number' => "TMP-ORD-{$tmpToken}",
                'invoice_number' => "TMP-INV-{$tmpToken}",
                'user_id' => $buyer->id,
                'status' => OrderStatus::Pending,
                'purchase_flow' => $effectiveFlow,
                'currency' => $currency,
                'subtotal_cents' => $subtotalCents,
                'tax_rate_bps' => $taxRateBps,
                'tax_cents' => $taxCents,
                'total_cents' => $totalCents,
                'platform_commission_cents' => $commissionTotalCents,
                'billing_name' => trim((string) ($billing['billing_name'] ?? $buyer->name)) ?: $buyer->name,
                'billing_email' => trim((string) ($billing['billing_email'] ?? $buyer->email)) ?: $buyer->email,
                'billing_company' => isset($billing['billing_company']) && trim($billing['billing_company']) !== '' ? trim($billing['billing_company']) : null,
                'billing_address' => isset($billing['billing_address']) && trim($billing['billing_address']) !== '' ? trim($billing['billing_address']) : null,
                'billing_snapshot' => $this->settings->invoiceBillingProfile(),
                'notes' => isset($billing['notes']) && trim($billing['notes']) !== '' ? trim($billing['notes']) : null,
                'expires_at' => $totalCents > 0 ? now()->addDays(7) : null,
            ])->save();

            $padded = str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);
            $order->forceFill([
                'order_number' => "ORD-{$year}-{$padded}",
                'invoice_number' => "INV-{$year}-{$padded}",
            ])->save();

            foreach ($preparedItems as $row) {
                /** @var Product $product */
                $product = $row['product'];
                $item = new OrderItem;
                $item->forceFill([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'seller_id' => $product->user_id,
                    'product_name' => $product->name,
                    'product_version' => $product->version,
                    'license_type' => $product->license_type,
                    'unit_price_cents' => $row['unit_price_cents'],
                    'quantity' => 1,
                    'line_total_cents' => $row['line_total_cents'],
                    'commission_rate_bps' => $row['commission_rate_bps'],
                    'commission_cents' => $row['commission_cents'],
                    'seller_net_cents' => $row['seller_net_cents'],
                ])->save();
            }

            if ($clearCart) {
                CartItem::query()
                    ->where('user_id', $buyer->id)
                    ->where('list_type', CartItem::LIST_CART)
                    ->whereIn('product_id', $eligibleProducts->pluck('id'))
                    ->delete();
            }

            if ($totalCents === 0) {
                $order = $this->fulfillOrder->handle($order);
            }

            return $order->load(['items.product', 'payments', 'entitlements']);
        });
    }
}
