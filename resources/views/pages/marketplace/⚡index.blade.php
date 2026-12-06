<?php

use App\Actions\Commerce\CreateOrder;
use App\Enums\PricingModel;
use App\Enums\PurchaseFlow;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Marketplace')] class extends Component
{
    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $pricing = '';

    #[Url(except: 'newest')]
    public string $sort = 'newest';

    #[Url(except: '')]
    public string $q = '';

    public function mount(): void
    {
        if (! in_array($this->pricing, ['', 'free', 'paid'], true)) {
            $this->pricing = '';
        }

        if (! in_array($this->sort, ['newest', 'price_asc', 'price_desc'], true)) {
            $this->sort = 'newest';
        }

        app(Seo::class)->set([
            'title' => 'Developer Marketplace',
            'description' => 'Production-grade Laravel packages, observability toolkits, and architectural starter blueprints with clear licensing and protected downloads.',
            'canonical' => route('marketplace.index'),
            'noindex' => $this->hasActiveFilters(),
        ]);
    }

    public function hasActiveFilters(): bool
    {
        return $this->category !== '' || $this->pricing !== '' || trim($this->q) !== '';
    }

    public function clearFilters(): void
    {
        $this->category = '';
        $this->pricing = '';
        $this->sort = 'newest';
        $this->q = '';
    }

    public function addToCart(int $productId): void
    {
        $user = auth()->user();

        if ($user === null) {
            $this->redirectRoute('login', navigate: true);

            return;
        }

        if (! $user->hasVerifiedEmail()) {
            $this->redirectRoute('verification.notice');

            return;
        }

        $product = Product::query()->published()->findOrFail($productId);

        if ($user->ownsProduct($product)) {
            Flux::toast(variant: 'success', text: __('You already own this package. Opening your library.'));
            $this->redirectRoute('dashboard.orders', navigate: true);

            return;
        }

        $item = CartItem::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->where('list_type', CartItem::LIST_CART)
            ->first() ?? new CartItem;

        $item->forceFill([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'list_type' => CartItem::LIST_CART,
            'license_type' => $product->license_type,
            'quantity' => 1,
        ])->save();

        unset($this->cartCount, $this->cartProductIds);

        Flux::toast(variant: 'success', text: __('Added ":name" to your cart.', ['name' => $product->name]));
    }

    public function saveForLater(int $productId): void
    {
        $user = auth()->user();

        if ($user === null) {
            $this->redirectRoute('login', navigate: true);

            return;
        }

        if (! $user->hasVerifiedEmail()) {
            $this->redirectRoute('verification.notice');

            return;
        }

        $product = Product::query()->published()->findOrFail($productId);

        $existing = CartItem::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->where('list_type', CartItem::LIST_SAVED)
            ->first();

        if ($existing !== null) {
            $existing->delete();
            unset($this->savedProductIds);
            Flux::toast(variant: 'success', text: __('Removed from saved items.'));

            return;
        }

        $saved = new CartItem;
        $saved->forceFill([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'list_type' => CartItem::LIST_SAVED,
            'license_type' => $product->license_type,
            'quantity' => 1,
        ])->save();

        unset($this->savedProductIds);
        Flux::toast(variant: 'success', text: __('Saved ":name" for later.', ['name' => $product->name]));
    }

    public function claimFree(int $productId, CreateOrder $createOrder): void
    {
        $user = auth()->user();

        if ($user === null) {
            $this->redirectRoute('login', navigate: true);

            return;
        }

        if (! $user->hasVerifiedEmail()) {
            $this->redirectRoute('verification.notice');

            return;
        }

        $product = Product::query()->published()->findOrFail($productId);

        if (! $product->isFree()) {
            $this->redirectRoute('checkout.index', ['product' => $product->slug], navigate: true);

            return;
        }

        if ($user->ownsProduct($product)) {
            $this->redirectRoute('dashboard.orders', navigate: true);

            return;
        }

        $order = $createOrder->handle($user, collect([$product]), PurchaseFlow::Free);

        Flux::toast(variant: 'success', text: __('Package unlocked in your library.'));
        $this->redirectRoute('orders.invoice', $order);
    }

    /**
     * @return Collection<int, ProductCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return ProductCategory::query()
            ->active()
            ->where('products_count', '>', 0)
            ->get();
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        $query = Product::query()
            ->published()
            ->with(['category:id,name,slug', 'seller:id,name'])
            ->when(
                $this->category !== '',
                fn (Builder $q) => $q->whereHas('category', fn (Builder $c) => $c->where('slug', $this->category)),
            )
            ->when(
                $this->pricing === 'free',
                fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('pricing_model', PricingModel::Free->value)->orWhere('price_cents', 0)),
            )
            ->when(
                $this->pricing === 'paid',
                fn (Builder $q) => $q->where('pricing_model', PricingModel::OneTime->value)->where('price_cents', '>', 0),
            )
            ->when(
                trim($this->q) !== '',
                fn (Builder $q) => $q->search($this->q),
            );

        match ($this->sort) {
            'price_asc' => $query->orderBy('price_cents')->orderByDesc('published_at'),
            'price_desc' => $query->orderByDesc('price_cents')->orderByDesc('published_at'),
            default => $query->orderByDesc('is_featured')->orderByDesc('published_at'),
        };

        return $query->limit(48)->get();
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function ownedProductIds(): array
    {
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        return $user->entitlements()->active()->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function cartProductIds(): array
    {
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        return $user->cartItems()->where('list_type', CartItem::LIST_CART)->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function savedProductIds(): array
    {
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        return $user->cartItems()->where('list_type', CartItem::LIST_SAVED)->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    #[Computed]
    public function cartCount(): int
    {
        return count($this->cartProductIds);
    }
}; ?>

<div data-test="marketplace-catalogue">
    {{-- 01 — Hero --}}
    <section class="relative overflow-hidden border-b border-ink-200 dark:border-ink-800">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 grid-field"></div>

        <div class="shell relative py-14 lg:py-20">
            <div class="flex flex-wrap items-start justify-between gap-6">
                <div class="max-w-3xl">
                    <x-app.ui.section-marker :number="1" label="Marketplace" accent />

                    <h1 class="mt-6 text-4xl font-semibold leading-[1.06] tracking-tightest text-ink-900 sm:text-5xl dark:text-ink-50">
                        {{ __('Production packages & developer blueprints.') }}
                    </h1>

                    <p class="mt-5 max-w-2xl text-base leading-relaxed text-ink-600 dark:text-ink-300">
                        {{ __('Laravel packages, observability suites, and architecture kits — instant checkout, pay-later invoicing, clear licenses, and protected release archives.') }}
                    </p>
                </div>

                @auth
                    <div class="flex flex-wrap items-center gap-2.5">
                        <a
                            href="{{ route('cart.index') }}"
                            wire:navigate
                            class="focus-ring inline-flex min-h-10 items-center gap-2 rounded-md border border-ink-300 bg-white px-4 py-2 text-sm font-medium text-ink-800 transition-colors hover:border-signal-600 hover:text-signal-700 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100 dark:hover:border-signal-400 dark:hover:text-signal-400"
                        >
                            <flux:icon name="shopping-cart" class="size-4" />
                            <span>{{ __('Cart') }}</span>
                            @if ($this->cartCount > 0)
                                <span class="rounded-full bg-signal-600 px-2 py-0.5 font-mono text-2xs font-semibold tabular-nums text-white dark:bg-signal-500 dark:text-ink-950">
                                    {{ $this->cartCount }}
                                </span>
                            @endif
                        </a>

                        <a
                            href="{{ route('dashboard.orders') }}"
                            wire:navigate
                            class="focus-ring inline-flex min-h-10 items-center gap-2 rounded-md border border-ink-200 px-4 py-2 text-sm font-medium text-ink-600 transition-colors hover:border-ink-400 hover:text-ink-900 dark:border-ink-800 dark:text-ink-300 dark:hover:border-ink-600 dark:hover:text-ink-50"
                        >
                            {{ __('My library & invoices') }}
                        </a>
                    </div>
                @endauth
            </div>
        </div>
    </section>

    {{-- 02 — Catalogue --}}
    <section class="shell py-12 lg:py-16" aria-labelledby="catalogue-heading">
        <div class="flex flex-col gap-4 border-b border-ink-200 pb-6 lg:flex-row lg:items-center lg:justify-between dark:border-ink-800">
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Filter by category') }}">
                <button
                    type="button"
                    wire:click="$set('category', '')"
                    @class([
                        'focus-ring rounded-md px-3 py-1.5 font-mono text-2xs uppercase tracking-widest transition-colors',
                        'bg-ink-900 text-white dark:bg-ink-100 dark:text-ink-900' => $category === '',
                        'border border-ink-200 text-ink-600 hover:border-ink-400 dark:border-ink-800 dark:text-ink-400' => $category !== '',
                    ])
                >
                    {{ __('All') }}
                </button>

                @foreach ($this->categories as $cat)
                    <button
                        type="button"
                        wire:key="mkt-cat-{{ $cat->id }}"
                        wire:click="$set('category', '{{ $cat->slug }}')"
                        @class([
                            'focus-ring rounded-md px-3 py-1.5 font-mono text-2xs uppercase tracking-widest transition-colors',
                            'bg-ink-900 text-white dark:bg-ink-100 dark:text-ink-900' => $category === $cat->slug,
                            'border border-ink-200 text-ink-600 hover:border-ink-400 dark:border-ink-800 dark:text-ink-400' => $category !== $cat->slug,
                        ])
                    >
                        {{ $cat->name }}
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <div class="relative">
                    <label for="marketplace-search" class="sr-only">{{ __('Search packages') }}</label>
                    <input
                        id="marketplace-search"
                        type="search"
                        wire:model.live.debounce.300ms="q"
                        placeholder="{{ __('Search packages…') }}"
                        class="focus-ring h-9 w-56 rounded-md border border-ink-200 bg-white px-3 text-sm text-ink-900 placeholder:text-ink-400 dark:border-ink-800 dark:bg-ink-950 dark:text-ink-50"
                    />
                </div>

                <select
                    aria-label="{{ __('Pricing filter') }}"
                    wire:model.live="pricing"
                    class="focus-ring h-9 rounded-md border border-ink-200 bg-white px-3 text-xs font-medium text-ink-700 dark:border-ink-800 dark:bg-ink-950 dark:text-ink-200"
                >
                    <option value="">{{ __('All pricing') }}</option>
                    <option value="paid">{{ __('Paid licenses') }}</option>
                    <option value="free">{{ __('Free packages') }}</option>
                </select>

                <select
                    aria-label="{{ __('Sort packages') }}"
                    wire:model.live="sort"
                    class="focus-ring h-9 rounded-md border border-ink-200 bg-white px-3 text-xs font-medium text-ink-700 dark:border-ink-800 dark:bg-ink-950 dark:text-ink-200"
                >
                    <option value="newest">{{ __('Featured & newest') }}</option>
                    <option value="price_asc">{{ __('Price: Low to High') }}</option>
                    <option value="price_desc">{{ __('Price: High to Low') }}</option>
                </select>
            </div>
        </div>

        <h2 id="catalogue-heading" class="sr-only">{{ __('Available packages') }}</h2>

        @if ($this->products->isEmpty())
            <div class="card-surface mt-10 grid place-items-center px-6 py-16 text-center">
                <p class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('No matching packages') }}</p>
                <p class="mt-2 max-w-md text-sm text-ink-600 dark:text-ink-300">
                    {{ __('Adjust your category, pricing, or search filter to browse available packages.') }}
                </p>
                @if ($this->hasActiveFilters())
                    <button
                        type="button"
                        wire:click="clearFilters"
                        class="focus-ring mt-5 rounded-md border border-ink-300 px-4 py-2 text-sm font-medium text-ink-800 hover:border-signal-600 dark:border-ink-700 dark:text-ink-100"
                    >
                        {{ __('Reset filters') }}
                    </button>
                @endif
            </div>
        @else
            <div class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->products as $product)
                    @php
                        $owned = in_array($product->id, $this->ownedProductIds, true);
                        $inCart = in_array($product->id, $this->cartProductIds, true);
                        $saved = in_array($product->id, $this->savedProductIds, true);
                    @endphp
                    <article
                        wire:key="product-card-{{ $product->id }}"
                        data-depth-card
                        class="card-surface flex flex-col justify-between p-6"
                    >
                        <div>
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($product->category)
                                        <span class="tag-pill">{{ $product->category->name }}</span>
                                    @endif
                                    <span class="rounded border border-ink-200 px-2 py-0.5 font-mono text-2xs text-ink-500 dark:border-ink-800 dark:text-ink-400">
                                        v{{ $product->version }}
                                    </span>
                                </div>

                                <span class="font-mono text-base font-semibold tabular-nums {{ $product->isFree() ? 'text-signal-700 dark:text-signal-400' : 'text-ink-900 dark:text-ink-50' }}">
                                    {{ $product->formattedPrice() }}
                                </span>
                            </div>

                            <h3 class="mt-4 text-lg font-semibold leading-snug tracking-tight text-ink-900 dark:text-ink-50">
                                <a
                                    href="{{ route('marketplace.show', $product->slug) }}"
                                    wire:navigate
                                    class="focus-ring transition-colors hover:text-signal-700 dark:hover:text-signal-400"
                                >
                                    {{ $product->name }}
                                </a>
                            </h3>

                            <p class="mt-2.5 text-sm leading-relaxed text-ink-600 dark:text-ink-400">
                                {{ $product->tagline }}
                            </p>

                            <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 font-mono text-2xs text-ink-500 dark:text-ink-400">
                                <span>{{ $product->license_type->label() }}</span>
                                <span aria-hidden="true">&middot;</span>
                                <span>{{ __('by :seller', ['seller' => $product->seller->name]) }}</span>
                            </div>
                        </div>

                        <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-ink-100 pt-4 dark:border-ink-800">
                            @if ($owned)
                                <a
                                    href="{{ route('dashboard.orders') }}"
                                    wire:navigate
                                    class="focus-ring inline-flex min-h-9 flex-1 items-center justify-center gap-1.5 rounded-md border border-signal-600 bg-signal-50 px-3 py-1.5 text-xs font-semibold text-signal-800 dark:border-signal-500 dark:bg-signal-950/50 dark:text-signal-300"
                                >
                                    {{ __('Owned · Open library') }}
                                </a>
                            @elseif ($product->isFree())
                                <button
                                    type="button"
                                    wire:click="claimFree({{ $product->id }})"
                                    class="focus-ring inline-flex min-h-9 flex-1 items-center justify-center rounded-md bg-signal-600 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                                >
                                    {{ __('Get free package') }}
                                </button>
                            @else
                                <a
                                    href="{{ route('checkout.index', ['product' => $product->slug]) }}"
                                    wire:navigate
                                    class="focus-ring inline-flex min-h-9 flex-1 items-center justify-center rounded-md bg-signal-600 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                                >
                                    {{ __('Buy now') }}
                                </a>

                                @if ($inCart)
                                    <a
                                        href="{{ route('cart.index') }}"
                                        wire:navigate
                                        class="focus-ring inline-flex min-h-9 items-center rounded-md border border-signal-600 px-3 py-1.5 text-xs font-medium text-signal-700 dark:border-signal-500 dark:text-signal-400"
                                    >
                                        {{ __('In cart') }}
                                    </a>
                                @else
                                    <button
                                        type="button"
                                        wire:click="addToCart({{ $product->id }})"
                                        class="focus-ring inline-flex min-h-9 items-center rounded-md border border-ink-300 px-3 py-1.5 text-xs font-medium text-ink-800 transition-colors hover:border-ink-900 dark:border-ink-700 dark:text-ink-200 dark:hover:border-ink-400"
                                    >
                                        {{ __('Add to cart') }}
                                    </button>
                                @endif
                            @endif

                            @if (! $owned)
                                <button
                                    type="button"
                                    wire:click="saveForLater({{ $product->id }})"
                                    aria-label="{{ $saved ? __('Remove from saved') : __('Save for later') }}"
                                    title="{{ $saved ? __('Saved for later') : __('Save for later') }}"
                                    @class([
                                        'focus-ring grid size-9 shrink-0 place-items-center rounded-md border transition-colors',
                                        'border-signal-500 bg-signal-50 text-signal-700 dark:bg-signal-950/40 dark:text-signal-400' => $saved,
                                        'border-ink-200 text-ink-500 hover:border-ink-400 hover:text-ink-900 dark:border-ink-800 dark:text-ink-400 dark:hover:text-ink-100' => ! $saved,
                                    ])
                                >
                                    <flux:icon name="bookmark" class="size-4" />
                                </button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>