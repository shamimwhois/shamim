<?php

use App\Actions\Commerce\CreateOrder;
use App\Enums\PurchaseFlow;
use App\Models\CartItem;
use App\Models\Entitlement;
use App\Models\Product;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Package')] class extends Component
{
    #[Locked]
    public Product $product;

    public string $activeTab = 'overview';

    public function mount(string $package): void
    {
        $resolved = Product::query()
            ->published()
            ->with(['category:id,name,slug', 'seller:id,name,role'])
            ->where('slug', $package)
            ->first();

        abort_if($resolved === null, 404);

        $this->product = $resolved;

        app(Seo::class)->set([
            'title' => $resolved->name,
            'description' => $resolved->tagline,
            'canonical' => route('marketplace.show', $resolved->slug),
            'type' => 'website',
        ]);
    }

    public function hydrate(): void
    {
        $this->product->loadMissing(['category:id,name,slug', 'seller:id,name,role']);
    }

    #[Computed]
    public function entitlement(): ?Entitlement
    {
        $user = auth()->user();

        if ($user === null) {
            return null;
        }

        return $user->entitlements()
            ->active()
            ->where('product_id', $this->product->id)
            ->first();
    }

    #[Computed]
    public function inCart(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        return $user->cartItems()
            ->where('product_id', $this->product->id)
            ->where('list_type', CartItem::LIST_CART)
            ->exists();
    }

    #[Computed]
    public function isSaved(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        return $user->cartItems()
            ->where('product_id', $this->product->id)
            ->where('list_type', CartItem::LIST_SAVED)
            ->exists();
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function related(): Collection
    {
        return Product::query()
            ->published()
            ->where('id', '!=', $this->product->id)
            ->with(['category:id,name,slug', 'seller:id,name'])
            ->limit(3)
            ->get();
    }

    public function addToCart(): void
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

        if ($this->entitlement !== null) {
            $this->redirectRoute('dashboard.orders', navigate: true);

            return;
        }

        $item = CartItem::query()
            ->where('user_id', $user->id)
            ->where('product_id', $this->product->id)
            ->where('list_type', CartItem::LIST_CART)
            ->first() ?? new CartItem;

        $item->forceFill([
            'user_id' => $user->id,
            'product_id' => $this->product->id,
            'list_type' => CartItem::LIST_CART,
            'license_type' => $this->product->license_type,
            'quantity' => 1,
        ])->save();

        unset($this->inCart);
        Flux::toast(variant: 'success', text: __('Added to cart.'));
    }

    public function toggleSaved(): void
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

        $existing = CartItem::query()
            ->where('user_id', $user->id)
            ->where('product_id', $this->product->id)
            ->where('list_type', CartItem::LIST_SAVED)
            ->first();

        if ($existing !== null) {
            $existing->delete();
            unset($this->isSaved);
            Flux::toast(variant: 'success', text: __('Removed from saved items.'));

            return;
        }

        $saved = new CartItem;
        $saved->forceFill([
            'user_id' => $user->id,
            'product_id' => $this->product->id,
            'list_type' => CartItem::LIST_SAVED,
            'license_type' => $this->product->license_type,
            'quantity' => 1,
        ])->save();

        unset($this->isSaved);
        Flux::toast(variant: 'success', text: __('Saved for later.'));
    }

    public function claimFree(CreateOrder $createOrder): void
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

        if (! $this->product->isFree()) {
            $this->redirectRoute('checkout.index', ['product' => $this->product->slug], navigate: true);

            return;
        }

        $order = $createOrder->handle($user, collect([$this->product]), PurchaseFlow::Free);

        Flux::toast(variant: 'success', text: __('Package unlocked!'));
        $this->redirectRoute('orders.invoice', $order);
    }

    public function createPayLaterInvoice(CreateOrder $createOrder): void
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

        $order = $createOrder->handle($user, collect([$this->product]), PurchaseFlow::PayLater);

        Flux::toast(variant: 'success', text: __('Invoice :inv created. Pay anytime within 7 days.', ['inv' => $order->invoice_number]));
        $this->redirectRoute('orders.invoice', $order);
    }
}; ?>

<div data-test="marketplace-package">
    {{-- Hero --}}
    <section class="relative overflow-hidden border-b border-ink-200 dark:border-ink-800">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 grid-field"></div>

        <div class="shell relative py-12 lg:py-16">
            <nav aria-label="{{ __('Breadcrumb') }}" class="mb-6">
                <ol class="flex flex-wrap items-center gap-2 font-mono text-2xs text-ink-500 dark:text-ink-400">
                    <li><a href="{{ route('marketplace.index') }}" wire:navigate class="focus-ring hover:text-signal-700 dark:hover:text-signal-400">{{ __('Marketplace') }}</a></li>
                    <li aria-hidden="true">/</li>
                    <li class="text-ink-800 dark:text-ink-200" aria-current="page">{{ $product->name }}</li>
                </ol>
            </nav>

            <div class="grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($product->category)
                            <span class="tag-pill border-signal-300 bg-signal-50 text-signal-800 dark:border-signal-800 dark:bg-signal-950/60 dark:text-signal-300">
                                {{ $product->category->name }}
                            </span>
                        @endif
                        <span class="tag-pill">v{{ $product->version }}</span>
                        <span class="tag-pill">{{ $product->license_type->label() }}</span>
                    </div>

                    <h1 class="mt-4 text-3xl font-semibold leading-tight tracking-tightest text-ink-900 sm:text-4xl dark:text-ink-50">
                        {{ $product->name }}
                    </h1>

                    <p class="mt-4 max-w-2xl text-base leading-relaxed text-ink-600 dark:text-ink-300">
                        {{ $product->tagline }}
                    </p>

                    <p class="mt-4 font-mono text-2xs text-ink-500 dark:text-ink-400">
                        {{ __('Published by :seller', ['seller' => $product->seller->name]) }}
                        @if ($product->published_at)
                            &middot; {{ __('Updated :date', ['date' => $product->updated_at?->isoFormat('ll') ?? $product->published_at->isoFormat('ll')]) }}
                        @endif
                    </p>
                </div>

                {{-- Purchase / Entitlement Card --}}
                <aside class="card-surface p-6 shadow-soft-2" aria-label="{{ __('Purchase options') }}">
                    <div class="flex items-baseline justify-between gap-3 border-b border-ink-100 pb-4 dark:border-ink-800">
                        <span class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">
                            {{ $product->pricing_model->label() }}
                        </span>
                        <span class="font-mono text-3xl font-semibold tabular-nums text-ink-900 dark:text-ink-50">
                            {{ $product->formattedPrice() }}
                        </span>
                    </div>

                    <p class="mt-3 text-xs leading-relaxed text-ink-600 dark:text-ink-400">
                        {{ $product->license_type->summary() }}
                    </p>

                    <div class="mt-5 space-y-2.5">
                        @if ($this->entitlement)
                            <div class="rounded-md border border-signal-300 bg-signal-50/70 p-3 dark:border-signal-800 dark:bg-signal-950/40">
                                <p class="font-mono text-2xs uppercase tracking-widest text-signal-700 dark:text-signal-400">{{ __('Active license') }}</p>
                                <p class="mt-1 font-mono text-xs font-semibold text-ink-900 dark:text-ink-50">{{ $this->entitlement->license_key }}</p>
                            </div>

                            @if ($product->hasArtifact())
                                <a
                                    href="{{ route('downloads.show', $this->entitlement) }}"
                                    class="focus-ring inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-md bg-signal-600 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                                >
                                    <flux:icon name="arrow-down-tray" class="size-4" />
                                    {{ __('Download release archive') }}
                                </a>
                            @endif

                            <a
                                href="{{ route('dashboard.orders') }}"
                                wire:navigate
                                class="focus-ring inline-flex min-h-10 w-full items-center justify-center rounded-md border border-ink-300 px-4 py-2 text-sm font-medium text-ink-800 hover:border-ink-900 dark:border-ink-700 dark:text-ink-100"
                            >
                                {{ __('View in my library') }}
                            </a>
                        @elseif ($product->isFree())
                            <button
                                type="button"
                                wire:click="claimFree"
                                class="focus-ring inline-flex min-h-11 w-full items-center justify-center rounded-md bg-signal-600 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                            >
                                {{ __('Get free package & download') }}
                            </button>
                        @else
                            <a
                                href="{{ route('checkout.index', ['product' => $product->slug]) }}"
                                wire:navigate
                                class="focus-ring inline-flex min-h-11 w-full items-center justify-center rounded-md bg-signal-600 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                            >
                                {{ __('Buy now — Instant checkout') }}
                            </a>

                            <div class="grid grid-cols-2 gap-2">
                                @if ($this->inCart)
                                    <a
                                        href="{{ route('cart.index') }}"
                                        wire:navigate
                                        class="focus-ring inline-flex min-h-10 items-center justify-center rounded-md border border-signal-600 px-3 py-2 text-xs font-semibold text-signal-700 dark:border-signal-500 dark:text-signal-400"
                                    >
                                        {{ __('View cart') }}
                                    </a>
                                @else
                                    <button
                                        type="button"
                                        wire:click="addToCart"
                                        class="focus-ring inline-flex min-h-10 items-center justify-center rounded-md border border-ink-300 px-3 py-2 text-xs font-medium text-ink-800 hover:border-ink-900 dark:border-ink-700 dark:text-ink-100"
                                    >
                                        {{ __('Add to cart') }}
                                    </button>
                                @endif

                                <button
                                    type="button"
                                    wire:click="toggleSaved"
                                    class="focus-ring inline-flex min-h-10 items-center justify-center rounded-md border border-ink-300 px-3 py-2 text-xs font-medium text-ink-800 hover:border-ink-900 dark:border-ink-700 dark:text-ink-100"
                                >
                                    {{ $this->isSaved ? __('Saved') : __('Save for later') }}
                                </button>
                            </div>

                            <button
                                type="button"
                                wire:click="createPayLaterInvoice"
                                class="focus-ring inline-flex min-h-9 w-full items-center justify-center rounded-md border border-dashed border-ink-300 px-3 py-1.5 font-mono text-2xs uppercase tracking-wider text-ink-600 transition-colors hover:border-signal-600 hover:text-signal-700 dark:border-ink-700 dark:text-ink-400 dark:hover:border-signal-400 dark:hover:text-signal-400"
                            >
                                {{ __('Generate invoice & pay later') }}
                            </button>
                        @endif
                    </div>

                    @if (filled($product->composer_package))
                        <div
                            x-data="{
                                copied: false,
                                copy() {
                                    const text = $refs.cmd.textContent.trim();
                                    if (navigator.clipboard) {
                                        navigator.clipboard.writeText(text).then(() => { this.copied = true; setTimeout(() => this.copied = false, 1600); });
                                    } else {
                                        const ta = document.createElement('textarea');
                                        ta.value = text;
                                        document.body.appendChild(ta);
                                        ta.select();
                                        document.execCommand('copy');
                                        ta.remove();
                                        this.copied = true;
                                        setTimeout(() => this.copied = false, 1600);
                                    }
                                }
                            }"
                            class="mt-5 rounded-md bg-ink-900 p-3.5 text-ink-100 dark:border dark:border-ink-800"
                        >
                            <code x-ref="cmd" class="block break-all font-mono text-xs text-signal-300">composer require {{ $product->composer_package }}</code>
                            <button type="button" @click="copy()" class="mt-2 font-mono text-2xs text-ink-300 hover:text-white">
                                <span x-show="! copied">{{ __('Copy command') }}</span>
                                <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                            </button>
                        </div>
                    @endif

                    @if (filled($product->docs_url) || filled($product->demo_url))
                        <div class="mt-4 flex flex-wrap gap-3 border-t border-ink-100 pt-4 text-xs dark:border-ink-800">
                            @if (filled($product->docs_url))
                                <a href="{{ $product->docs_url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-signal-700 hover:underline dark:text-signal-400">
                                    {{ __('Documentation ↗') }}
                                </a>
                            @endif
                            @if (filled($product->demo_url))
                                <a href="{{ $product->demo_url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-signal-700 hover:underline dark:text-signal-400">
                                    {{ __('Live demo ↗') }}
                                </a>
                            @endif
                        </div>
                    @endif
                </aside>
            </div>
        </div>
    </section>

    {{-- Details Tabs --}}
    <section class="shell py-12 lg:py-16">
        <div class="flex flex-wrap gap-2 border-b border-ink-200 pb-4 dark:border-ink-800" role="tablist">
            @foreach (['overview' => __('Overview'), 'requirements' => __('Requirements & License'), 'changelog' => __('Changelog')] as $key => $label)
                <button
                    type="button"
                    role="tab"
                    wire:click="$set('activeTab', '{{ $key }}')"
                    @class([
                        'focus-ring rounded-md px-3.5 py-1.5 font-mono text-2xs uppercase tracking-widest transition-colors',
                        'bg-ink-900 text-white dark:bg-ink-100 dark:text-ink-900' => $activeTab === $key,
                        'text-ink-600 hover:text-ink-900 dark:text-ink-400 dark:hover:text-ink-100' => $activeTab !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="mt-8 max-w-3xl">
            @if ($activeTab === 'overview')
                @if (! empty($product->features_json))
                    <div class="mb-8 rounded-lg border border-ink-200 bg-white p-5 dark:border-ink-800 dark:bg-ink-900/50">
                        <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                            {{ __('Included capabilities') }}
                        </h2>
                        <ul class="mt-4 space-y-2.5">
                            @foreach ($product->features_json as $feature)
                                <li class="flex items-start gap-2.5 text-sm text-ink-700 dark:text-ink-200">
                                    <flux:icon name="check" class="mt-0.5 size-4 shrink-0 text-signal-600 dark:text-signal-400" />
                                    <span>{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="prose-editorial">
                    {!! $product->description_html !!}
                </div>
            @elseif ($activeTab === 'requirements')
                <div class="space-y-6">
                    @if (! empty($product->requirements_json))
                        <div>
                            <h2 class="text-base font-semibold text-ink-900 dark:text-ink-50">{{ __('System requirements') }}</h2>
                            <ul class="mt-3 flex flex-wrap gap-2">
                                @foreach ($product->requirements_json as $req)
                                    <li class="rounded-md border border-ink-200 bg-white px-3 py-1.5 font-mono text-xs text-ink-700 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-200">
                                        {{ $req }}
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="rounded-lg border border-ink-200 bg-white p-5 dark:border-ink-800 dark:bg-ink-900/50">
                        <h2 class="text-base font-semibold text-ink-900 dark:text-ink-50">{{ $product->license_type->label() }}</h2>
                        <p class="mt-2 text-sm leading-relaxed text-ink-600 dark:text-ink-300">
                            {{ $product->license_type->summary() }}
                        </p>
                        <p class="mt-3 text-xs text-ink-500 dark:text-ink-400">
                            {{ __('Every paid purchase includes a verifiable license key, downloadable sequential invoice, and permanent access to the purchased release archive inside your account library.') }}
                        </p>
                    </div>
                </div>
            @else
                <div class="rounded-lg border border-ink-200 bg-white p-6 dark:border-ink-800 dark:bg-ink-900/50">
                    <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                        {{ __('Release history · Current v:ver', ['ver' => $product->version]) }}
                    </h2>
                    <div class="mt-4 whitespace-pre-line font-mono text-xs leading-relaxed text-ink-700 dark:text-ink-300">
                        {{ $product->changelog ?: __('Initial release v').$product->version }}
                    </div>
                </div>
            @endif
        </div>
    </section>

    @if ($this->related->isNotEmpty())
        <section class="border-t border-ink-200 py-14 dark:border-ink-800">
            <div class="shell">
                <h2 class="text-xl font-semibold tracking-tight text-ink-900 dark:text-ink-50">{{ __('More packages') }}</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($this->related as $item)
                        <a
                            href="{{ route('marketplace.show', $item->slug) }}"
                            wire:navigate
                            class="card-surface block p-5 transition-colors hover:border-signal-500"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-2xs text-ink-500 dark:text-ink-400">v{{ $item->version }}</span>
                                <span class="font-mono text-sm font-semibold text-ink-900 dark:text-ink-50">{{ $item->formattedPrice() }}</span>
                            </div>
                            <h3 class="mt-2 text-base font-semibold text-ink-900 dark:text-ink-50">{{ $item->name }}</h3>
                            <p class="mt-1.5 line-clamp-2 text-xs text-ink-600 dark:text-ink-400">{{ $item->tagline }}</p>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</div>