<?php

use App\Actions\Commerce\CreateOrder;
use App\Enums\PurchaseFlow;
use App\Models\CartItem;
use App\Services\SiteSettings;
use App\Support\Money;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Cart')] class extends Component
{
    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Cart & Saved Packages',
            'noindex' => true,
        ]);
    }

    /**
     * @return Collection<int, CartItem>
     */
    #[Computed]
    public function cartItems(): Collection
    {
        return auth()->user()->cartItems()
            ->where('list_type', CartItem::LIST_CART)
            ->with(['product.category:id,name,slug', 'product.seller:id,name'])
            ->latest()
            ->get()
            ->filter(fn (CartItem $item): bool => $item->product !== null && $item->product->isPublished())
            ->values();
    }

    /**
     * @return Collection<int, CartItem>
     */
    #[Computed]
    public function savedItems(): Collection
    {
        return auth()->user()->cartItems()
            ->where('list_type', CartItem::LIST_SAVED)
            ->with(['product.category:id,name,slug', 'product.seller:id,name'])
            ->latest()
            ->get()
            ->filter(fn (CartItem $item): bool => $item->product !== null && $item->product->isPublished())
            ->values();
    }

    #[Computed]
    public function hasMixedCurrencies(): bool
    {
        return $this->cartItems
            ->reject(fn (CartItem $item): bool => $item->product->isFree())
            ->pluck('product.currency')
            ->map(fn (mixed $c): string => strtoupper(trim((string) $c)))
            ->unique()
            ->count() > 1;
    }

    #[Computed]
    public function subtotalCents(): int
    {
        return (int) $this->cartItems->sum(fn (CartItem $item): int => $item->product->isFree() ? 0 : $item->product->price_cents);
    }

    #[Computed]
    public function taxCents(): int
    {
        $bps = app(SiteSettings::class)->taxRateBps();

        return $this->subtotalCents > 0 ? (int) round(($this->subtotalCents * $bps) / 10000) : 0;
    }

    #[Computed]
    public function totalCents(): int
    {
        return $this->subtotalCents + $this->taxCents;
    }

    #[Computed]
    public function currency(): string
    {
        $paid = $this->cartItems->first(fn (CartItem $item): bool => ! $item->product->isFree());
        $first = $paid ?? $this->cartItems->first();

        return $first?->product->currency ?? app(SiteSettings::class)->defaultCurrency();
    }

    public function moveToSaved(int $itemId): void
    {
        $item = auth()->user()->cartItems()->where('list_type', CartItem::LIST_CART)->findOrFail($itemId);

        $saved = CartItem::query()
            ->where('user_id', auth()->id())
            ->where('product_id', $item->product_id)
            ->where('list_type', CartItem::LIST_SAVED)
            ->first() ?? new CartItem;

        $saved->forceFill([
            'user_id' => auth()->id(),
            'product_id' => $item->product_id,
            'list_type' => CartItem::LIST_SAVED,
            'license_type' => $item->license_type,
            'quantity' => 1,
        ])->save();

        $item->delete();
        unset($this->cartItems, $this->savedItems, $this->subtotalCents, $this->taxCents, $this->totalCents);
        Flux::toast(variant: 'success', text: __('Moved to Saved for later.'));
    }

    public function moveToCart(int $itemId): void
    {
        $item = auth()->user()->cartItems()->where('list_type', CartItem::LIST_SAVED)->findOrFail($itemId);

        $cart = CartItem::query()
            ->where('user_id', auth()->id())
            ->where('product_id', $item->product_id)
            ->where('list_type', CartItem::LIST_CART)
            ->first() ?? new CartItem;

        $cart->forceFill([
            'user_id' => auth()->id(),
            'product_id' => $item->product_id,
            'list_type' => CartItem::LIST_CART,
            'license_type' => $item->license_type,
            'quantity' => 1,
        ])->save();

        $item->delete();
        unset($this->cartItems, $this->savedItems, $this->subtotalCents, $this->taxCents, $this->totalCents);
        Flux::toast(variant: 'success', text: __('Moved to your cart.'));
    }

    public function removeItem(int $itemId): void
    {
        auth()->user()->cartItems()->whereKey($itemId)->delete();
        unset($this->cartItems, $this->savedItems, $this->subtotalCents, $this->taxCents, $this->totalCents);
        Flux::toast(variant: 'success', text: __('Item removed.'));
    }

    public function createPayLaterOrder(CreateOrder $createOrder): void
    {
        if ($this->cartItems->isEmpty()) {
            return;
        }

        $products = $this->cartItems->pluck('product');
        $order = $createOrder->handle(auth()->user(), $products, PurchaseFlow::PayLater, [], clearCart: true);

        Flux::toast(variant: 'success', text: __('Invoice :inv created. You can pay anytime within 7 days.', ['inv' => $order->invoice_number]));
        $this->redirectRoute('orders.invoice', $order);
    }
}; ?>

<div class="shell py-14 lg:py-18">
    <div class="flex flex-wrap items-end justify-between gap-4 border-b border-ink-200 pb-6 dark:border-ink-800">
        <div>
            <p class="font-mono text-2xs uppercase tracking-widest text-signal-700 dark:text-signal-400">{{ __('Marketplace') }}</p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tightest text-ink-900 dark:text-ink-50">{{ __('Your cart & saved items') }}</h1>
        </div>
        <a href="{{ route('marketplace.index') }}" wire:navigate class="font-mono text-xs text-signal-700 hover:underline dark:text-signal-400">
            &larr; {{ __('Continue browsing') }}
        </a>
    </div>

    <div class="mt-10 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-8">
            {{-- Cart list --}}
            <section aria-labelledby="cart-items-heading">
                <h2 id="cart-items-heading" class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                    {{ __('In cart') }} ({{ $this->cartItems->count() }})
                </h2>

                @if ($this->cartItems->isEmpty())
                    <div class="card-surface mt-4 p-8 text-center">
                        <p class="text-sm text-ink-600 dark:text-ink-400">{{ __('Your cart is currently empty.') }}</p>
                        <a href="{{ route('marketplace.index') }}" wire:navigate class="mt-4 inline-flex rounded-md bg-signal-600 px-4 py-2 text-xs font-semibold text-white dark:bg-signal-500 dark:text-ink-950">
                            {{ __('Browse packages') }}
                        </a>
                    </div>
                @else
                    <ul class="mt-4 divide-y divide-ink-200 rounded-lg border border-ink-200 bg-white dark:divide-ink-800 dark:border-ink-800 dark:bg-ink-950">
                        @foreach ($this->cartItems as $item)
                            <li wire:key="cart-row-{{ $item->id }}" class="flex flex-wrap items-center justify-between gap-4 p-5">
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('marketplace.show', $item->product->slug) }}" wire:navigate class="text-base font-semibold text-ink-900 hover:text-signal-700 dark:text-ink-50 dark:hover:text-signal-400">
                                        {{ $item->product->name }}
                                    </a>
                                    <p class="mt-1 font-mono text-2xs text-ink-500 dark:text-ink-400">
                                        v{{ $item->product->version }} &middot; {{ $item->product->license_type->label() }}
                                    </p>
                                    <div class="mt-3 flex flex-wrap gap-3 text-xs">
                                        <button type="button" wire:click="moveToSaved({{ $item->id }})" class="text-ink-600 hover:text-signal-700 dark:text-ink-400 dark:hover:text-signal-400">
                                            {{ __('Save for later') }}
                                        </button>
                                        <button type="button" wire:click="removeItem({{ $item->id }})" class="text-red-600 hover:underline dark:text-red-400">
                                            {{ __('Remove') }}
                                        </button>
                                    </div>
                                </div>

                                <span class="font-mono text-base font-semibold tabular-nums text-ink-900 dark:text-ink-50">
                                    {{ $item->product->formattedPrice() }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Saved for later --}}
            @if ($this->savedItems->isNotEmpty())
                <section aria-labelledby="saved-items-heading">
                    <h2 id="saved-items-heading" class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                        {{ __('Saved for later') }} ({{ $this->savedItems->count() }})
                    </h2>

                    <ul class="mt-4 divide-y divide-ink-200 rounded-lg border border-ink-200 bg-white dark:divide-ink-800 dark:border-ink-800 dark:bg-ink-950">
                        @foreach ($this->savedItems as $saved)
                            <li wire:key="saved-row-{{ $saved->id }}" class="flex flex-wrap items-center justify-between gap-4 p-5">
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('marketplace.show', $saved->product->slug) }}" wire:navigate class="text-sm font-semibold text-ink-900 hover:text-signal-700 dark:text-ink-50 dark:hover:text-signal-400">
                                        {{ $saved->product->name }}
                                    </a>
                                    <p class="mt-1 font-mono text-2xs text-ink-500 dark:text-ink-400">
                                        {{ $saved->product->formattedPrice() }} &middot; {{ $saved->product->license_type->label() }}
                                    </p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="moveToCart({{ $saved->id }})" class="rounded-md border border-ink-300 px-3 py-1.5 text-xs font-medium text-ink-800 hover:border-signal-600 dark:border-ink-700 dark:text-ink-100">
                                        {{ __('Move to cart') }}
                                    </button>
                                    <button type="button" wire:click="removeItem({{ $saved->id }})" class="rounded-md px-2 py-1.5 text-xs text-red-600 hover:underline dark:text-red-400">
                                        {{ __('Remove') }}
                                    </button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        {{-- Summary --}}
        <aside class="card-surface p-6">
            <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('Order summary') }}</h2>

            <dl class="mt-4 space-y-2.5 text-sm">
                <div class="flex justify-between">
                    <dt class="text-ink-600 dark:text-ink-400">{{ __('Subtotal') }}</dt>
                    <dd class="font-mono tabular-nums text-ink-900 dark:text-ink-50">{{ Money::format($this->subtotalCents, $this->currency) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-ink-600 dark:text-ink-400">{{ __('Tax') }}</dt>
                    <dd class="font-mono tabular-nums text-ink-900 dark:text-ink-50">{{ Money::format($this->taxCents, $this->currency) }}</dd>
                </div>
                <div class="flex justify-between border-t border-ink-200 pt-3 font-semibold dark:border-ink-800">
                    <dt class="text-ink-900 dark:text-ink-50">{{ __('Total') }}</dt>
                    <dd class="font-mono text-base tabular-nums text-ink-900 dark:text-ink-50">{{ Money::format($this->totalCents, $this->currency) }}</dd>
                </div>
            </dl>

            @if ($this->hasMixedCurrencies)
                <div role="alert" class="mt-5 rounded-md border border-amber-300 bg-amber-50 p-3.5 text-xs leading-relaxed text-amber-900 dark:border-amber-700/70 dark:bg-amber-950/40 dark:text-amber-200">
                    {{ __('Your cart contains paid packages in multiple currencies. Save one currency for later so each order settles in a single currency.') }}
                </div>
            @endif

            @if ($this->cartItems->isNotEmpty())
                <div class="mt-6 space-y-2.5">
                    @if ($this->hasMixedCurrencies)
                        <span class="inline-flex min-h-11 w-full cursor-not-allowed items-center justify-center rounded-md bg-ink-200 px-4 py-2.5 text-sm font-semibold text-ink-500 dark:bg-ink-800 dark:text-ink-400">
                            {{ __('Resolve mixed currencies to checkout') }}
                        </span>
                    @else
                        <a
                            href="{{ route('checkout.index') }}"
                            wire:navigate
                            class="focus-ring inline-flex min-h-11 w-full items-center justify-center rounded-md bg-signal-600 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                        >
                            {{ __('Proceed to checkout') }}
                        </a>

                        <button
                            type="button"
                            wire:click="createPayLaterOrder"
                            class="focus-ring inline-flex min-h-10 w-full items-center justify-center rounded-md border border-ink-300 px-4 py-2 text-xs font-medium text-ink-800 hover:border-signal-600 dark:border-ink-700 dark:text-ink-100"
                        >
                            {{ __('Create invoice & pay later') }}
                        </button>
                    @endif
                </div>
            @endif
        </aside>
    </div>
</div>
