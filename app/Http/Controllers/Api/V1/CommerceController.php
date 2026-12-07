<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Commerce\CancelOrder;
use App\Actions\Commerce\CreateOrder;
use App\Actions\Commerce\InitiatePayment;
use App\Enums\PurchaseFlow;
use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\SiteSettings;
use App\Support\ApiPresenter;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommerceController extends Controller
{
    public function cart(Request $request, SiteSettings $settings): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $items = CartItem::query()
            ->where('user_id', $user->id)
            ->whereHas('product', fn ($q) => $q->published())
            ->with(['product.category', 'product.seller'])
            ->latest()
            ->get();

        $activeItems = $items->where('list_type', CartItem::LIST_CART)->values();
        $savedItems = $items->where('list_type', CartItem::LIST_SAVED)->values();

        $currency = $settings->defaultCurrency();
        $subtotalCents = (int) $activeItems->sum(fn (CartItem $item): int => $item->product->price_cents);
        $taxRateBps = $settings->taxRateBps();
        $taxCents = $subtotalCents > 0 ? (int) round(($subtotalCents * $taxRateBps) / 10000) : 0;
        $totalCents = $subtotalCents + $taxCents;

        $serializeItem = static fn (CartItem $item): array => [
            'id' => $item->id,
            'product_id' => $item->product_id,
            'saved_for_later' => $item->list_type === CartItem::LIST_SAVED,
            'product' => ApiPresenter::productSummary($item->product),
        ];

        return response()->json([
            'items' => array_values($activeItems->map($serializeItem)->all()),
            'saved_items' => array_values($savedItems->map($serializeItem)->all()),
            'summary' => [
                'count' => $activeItems->count(),
                'currency' => $currency,
                'subtotal_cents' => $subtotalCents,
                'formatted_subtotal' => Money::format($subtotalCents, $currency),
                'tax_rate_bps' => $taxRateBps,
                'tax_cents' => $taxCents,
                'formatted_tax' => Money::format($taxCents, $currency),
                'total_cents' => $totalCents,
                'formatted_total' => Money::format($totalCents, $currency),
            ],
        ]);
    }

    public function addToCart(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{product_id: int, saved_for_later?: bool} $validated */
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'saved_for_later' => ['sometimes', 'boolean'],
        ]);

        $product = Product::query()->findOrFail($validated['product_id']);

        if (! $product->isPublished()) {
            return response()->json(['message' => 'This package is not available for purchase.'], 422);
        }

        if ($user->ownsProduct($product)) {
            return response()->json(['message' => 'You already own an active license for this package.'], 422);
        }

        $isSaved = (bool) ($validated['saved_for_later'] ?? false);

        $item = CartItem::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->first() ?? new CartItem;
        $item->forceFill([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'list_type' => $isSaved ? CartItem::LIST_SAVED : CartItem::LIST_CART,
            'license_type' => $product->license_type,
            'quantity' => 1,
        ])->save();

        return response()->json([
            'message' => $isSaved ? 'Saved for later.' : 'Added to cart.',
            'cart_count' => CartItem::query()->where('user_id', $user->id)->where('list_type', CartItem::LIST_CART)->count(),
        ], 201);
    }

    public function removeFromCart(Request $request, Product $product): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        CartItem::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->delete();

        return response()->json([
            'message' => 'Item removed from cart.',
            'cart_count' => CartItem::query()->where('user_id', $user->id)->where('list_type', CartItem::LIST_CART)->count(),
        ]);
    }

    public function clearCart(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        CartItem::query()->where('user_id', $user->id)->where('list_type', CartItem::LIST_CART)->delete();

        return response()->json(['message' => 'Cart cleared.', 'cart_count' => 0]);
    }

    public function gateways(Request $request, PaymentGatewayManager $manager, SiteSettings $settings): JsonResponse
    {
        $currency = strtoupper(trim((string) $request->query('currency', $settings->defaultCurrency())));

        $list = $manager->availableForCurrency($currency)
            ->map(fn (PaymentGateway $gateway): array => ApiPresenter::paymentGatewayPublic($gateway))
            ->values()
            ->all();

        return response()->json([
            'currency' => $currency,
            'gateways' => $list,
        ]);
    }

    public function orders(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->with(['items', 'payments', 'entitlements.product'])
            ->latest()
            ->paginate(15);

        return response()->json([
            'data' => collect($orders->items())
                ->map(fn (Order $order): array => ApiPresenter::order($order))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function showOrder(Order $order, PaymentGatewayManager $manager): JsonResponse
    {
        Gate::authorize('view', $order);

        $order->load(['items', 'payments', 'entitlements.product']);

        $gateways = $manager->availableForCurrency($order->currency)
            ->map(fn (PaymentGateway $g): array => ApiPresenter::paymentGatewayPublic($g))
            ->values()
            ->all();

        return response()->json([
            'order' => ApiPresenter::order($order),
            'available_gateways' => $gateways,
        ]);
    }

    public function createOrder(Request $request, CreateOrder $createOrder): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{flow: string, product_ids?: list<int>, billing_name?: string, billing_email?: string, billing_company?: string|null, billing_address?: string|null, notes?: string|null} $validated */
        $validated = $request->validate([
            'flow' => ['required', Rule::enum(PurchaseFlow::class)],
            'product_ids' => ['nullable', 'array', 'min:1', 'max:20'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'billing_name' => ['nullable', 'string', 'min:2', 'max:160'],
            'billing_email' => ['nullable', 'email:rfc', 'max:255'],
            'billing_company' => ['nullable', 'string', 'max:160'],
            'billing_address' => ['nullable', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $flow = PurchaseFlow::from($validated['flow']);
        $clearCart = false;

        if (! empty($validated['product_ids'])) {
            $products = Product::query()->whereIn('id', $validated['product_ids'])->get();
        } else {
            $cartProductIds = CartItem::query()
                ->where('user_id', $user->id)
                ->where('list_type', CartItem::LIST_CART)
                ->pluck('product_id')
                ->all();
            $products = Product::query()->whereIn('id', $cartProductIds)->get();
            $clearCart = true;
        }

        if ($products->isEmpty()) {
            throw ValidationException::withMessages([
                'products' => ['Your cart is empty. Select at least one package to create an order.'],
            ]);
        }

        $order = $createOrder->handle(
            buyer: $user,
            products: $products,
            flow: $flow,
            billing: [
                'billing_name' => $validated['billing_name'] ?? $user->name,
                'billing_email' => $validated['billing_email'] ?? $user->email,
                'billing_company' => $validated['billing_company'] ?? null,
                'billing_address' => $validated['billing_address'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ],
            clearCart: $clearCart,
        );

        $order->load(['items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => $order->isPaid()
                ? 'Order completed and licenses issued.'
                : 'Invoice created. Proceed with a configured payment gateway or pay later from your orders.',
            'order' => ApiPresenter::order($order),
        ], 201);
    }

    public function initiatePayment(Request $request, Order $order, InitiatePayment $initiatePayment): JsonResponse
    {
        Gate::authorize('pay', $order);

        /** @var array{gateway_driver: string, manual_reference?: string|null, manual_sender?: string|null, billing_phone?: string|null, crypto_currency?: string|null} $validated */
        $validated = $request->validate([
            'gateway_driver' => ['required', 'string', 'max:32'],
            'manual_reference' => ['nullable', 'string', 'max:120'],
            'manual_sender' => ['nullable', 'string', 'max:120'],
            'billing_phone' => ['nullable', 'string', 'max:32'],
            'crypto_currency' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9]+$/'],
        ]);

        $result = $initiatePayment->handle($order, $validated['gateway_driver'], [
            'manual_reference' => $validated['manual_reference'] ?? null,
            'manual_sender' => $validated['manual_sender'] ?? null,
            'billing_phone' => $validated['billing_phone'] ?? null,
            'crypto_currency' => $validated['crypto_currency'] ?? null,
        ]);

        if ($result['result']->status === 'failed') {
            throw ValidationException::withMessages([
                'gateway_driver' => [$result['result']->message ?? 'Payment initiation failed.'],
            ]);
        }

        $order->refresh()->load(['items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => $result['result']->message,
            'redirect_url' => $result['result']->redirectUrl,
            'awaiting_manual_review' => $result['result']->status === 'pending_review',
            'order' => ApiPresenter::order($order),
            'payment' => ApiPresenter::payment($result['payment']),
        ]);
    }

    public function cancelOrder(Request $request, Order $order, CancelOrder $cancelOrder): JsonResponse
    {
        Gate::authorize('view', $order);

        /** @var array{reason?: string|null} $validated */
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:240'],
        ]);

        $updated = $cancelOrder->handle($order, $validated['reason'] ?? 'Cancelled by customer');
        $updated->load(['items', 'payments', 'entitlements.product']);

        return response()->json([
            'message' => 'Order cancelled.',
            'order' => ApiPresenter::order($updated),
        ]);
    }
}
