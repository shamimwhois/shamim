<?php

use App\Actions\Commerce\CancelOrder;
use App\Models\CartItem;
use App\Models\Entitlement;
use App\Models\Order;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app.dashboard')] #[Title('Library & Orders')] class extends Component
{
    public string $tab = 'library';

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Library & Orders',
            'noindex' => true,
        ]);
    }

    #[Computed]
    public function entitlementsCount(): int
    {
        return auth()->user()->entitlements()->count();
    }

    #[Computed]
    public function ordersCount(): int
    {
        return auth()->user()->orders()->count();
    }

    #[Computed]
    public function savedItemsCount(): int
    {
        return auth()->user()->cartItems()
            ->where('list_type', CartItem::LIST_SAVED)
            ->whereHas('product', fn ($q) => $q->published())
            ->count();
    }

    /**
     * @return Collection<int, Entitlement>
     */
    #[Computed]
    public function entitlements(): Collection
    {
        return auth()->user()->entitlements()
            ->with(['product:id,name,slug,version,artifact_path,artifact_name,license_type', 'order:id,order_number,invoice_number'])
            ->latest('id')
            ->limit(100)
            ->get();
    }

    /**
     * @return Collection<int, Order>
     */
    #[Computed]
    public function orders(): Collection
    {
        return auth()->user()->orders()
            ->with(['items:id,order_id,product_name,product_version,line_total_cents', 'latestPayment'])
            ->latest('id')
            ->limit(100)
            ->get();
    }

    /**
     * @return Collection<int, CartItem>
     */
    #[Computed]
    public function savedItems(): Collection
    {
        return auth()->user()->cartItems()
            ->where('list_type', CartItem::LIST_SAVED)
            ->with('product:id,name,slug,tagline,pricing_model,price_cents,currency,version,status,published_at')
            ->latest('id')
            ->limit(100)
            ->get()
            ->filter(fn (CartItem $item): bool => $item->product !== null && $item->product->isPublished())
            ->values();
    }

    public function cancelPendingOrder(int $orderId, CancelOrder $cancelOrder): void
    {
        $order = auth()->user()->orders()->findOrFail($orderId);
        Gate::authorize('view', $order);

        $cancelOrder->handle($order);
        unset($this->orders, $this->ordersCount);
        Flux::toast(variant: 'success', text: __('Order :num cancelled.', ['num' => $order->order_number]));
    }

    public function removeSaved(int $itemId): void
    {
        auth()->user()->cartItems()->where('list_type', CartItem::LIST_SAVED)->whereKey($itemId)->delete();
        unset($this->savedItems, $this->savedItemsCount);
        Flux::toast(variant: 'success', text: __('Removed from saved list.'));
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Workspace"
        title="Library & Orders"
        description="Your licensed packages, protected release downloads, invoices, and saved items."
        :breadcrumbs="[['label' => 'Workspace', 'href' => route('dashboard.index')], ['label' => 'Library & Orders']]"
    >
        <x-slot:actions>
            <a
                href="{{ route('marketplace.index') }}"
                wire:navigate
                class="sui-focus inline-flex items-center gap-1.5 rounded-md bg-sui-accent px-4 py-2 text-xs font-semibold text-sui-ink-on-accent"
            >
                {{ __('Browse marketplace') }}
            </a>
        </x-slot:actions>
    </x-app.ui.header>

    <x-app.ui.body>
        @if (session('status'))
            <div class="rounded-lg border border-signal-300 bg-signal-50 px-4 py-3 text-sm text-signal-900 dark:border-signal-800 dark:bg-signal-950/40 dark:text-signal-200">
                {{ session('status') }}
            </div>
        @endif

        <div class="flex flex-wrap gap-2">
            @foreach ([
                'library' => __('Licensed packages').' ('.$this->entitlementsCount.')',
                'orders' => __('Orders & invoices').' ('.$this->ordersCount.')',
                'saved' => __('Saved for later').' ('.$this->savedItemsCount.')',
            ] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('tab', '{{ $key }}')"
                    @class([
                        'sui-focus rounded-md px-3.5 py-2 text-xs font-semibold transition-colors',
                        'bg-sui-accent text-sui-ink-on-accent' => $tab === $key,
                        'border border-sui-hairline bg-sui-surface text-sui-body hover:text-sui-ink' => $tab !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($tab === 'library')
            <x-app.ui.section title="Your packages & licenses" icon="cube">
                @if ($this->entitlements->isEmpty())
                    <x-app.ui.empty-state
                        icon="cube"
                        title="No licensed packages yet"
                        description="Claim a free toolkit or purchase a package from the Marketplace to unlock downloads and license keys here."
                    />
                @else
                    <div class="divide-y divide-sui-hairline">
                        @foreach ($this->entitlements as $entitlement)
                            <div wire:key="ent-{{ $entitlement->id }}" class="flex flex-wrap items-center justify-between gap-4 py-4">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('marketplace.show', $entitlement->product->slug) }}" wire:navigate class="text-sm font-semibold text-sui-ink hover:underline">
                                            {{ $entitlement->product->name }}
                                        </a>
                                        <span class="font-mono text-2xs text-sui-muted">v{{ $entitlement->product->version }}</span>
                                        @if ($entitlement->isActive())
                                            <span class="sui-chip-success">{{ __('Active') }}</span>
                                        @else
                                            <span class="sui-chip-danger">{{ __('Revoked') }}</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 font-mono text-xs text-sui-body">
                                        {{ __('License:') }} <span class="font-semibold text-sui-ink">{{ $entitlement->license_key }}</span>
                                        &middot; {{ $entitlement->license_type->label() }}
                                        &middot; {{ __('Downloads:') }} {{ $entitlement->downloads_count }}
                                    </p>
                                    @if ($entitlement->revocation_reason)
                                        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $entitlement->revocation_reason }}</p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($entitlement->isActive() && $entitlement->product->hasArtifact())
                                        <a
                                            href="{{ route('downloads.show', $entitlement) }}"
                                            class="sui-focus inline-flex items-center gap-1.5 rounded-md bg-sui-accent px-3.5 py-1.5 text-xs font-semibold text-sui-ink-on-accent"
                                        >
                                            <flux:icon name="arrow-down-tray" class="size-3.5" />
                                            {{ __('Download') }}
                                        </a>
                                    @endif

                                    @if ($entitlement->order)
                                        <a
                                            href="{{ route('orders.invoice', $entitlement->order) }}"
                                            class="sui-focus inline-flex items-center rounded-md border border-sui-hairline px-3 py-1.5 text-xs font-medium text-sui-body hover:text-sui-ink"
                                        >
                                            {{ $entitlement->order->invoice_number }}
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-app.ui.section>
        @elseif ($tab === 'orders')
            <x-app.ui.section title="Order & invoice history" icon="receipt-percent">
                @if ($this->orders->isEmpty())
                    <x-app.ui.empty-state
                        icon="receipt-percent"
                        title="No orders yet"
                        description="Invoices for instant checkouts, free claims, and pay-later orders appear here."
                    />
                @else
                    <div class="divide-y divide-sui-hairline">
                        @foreach ($this->orders as $order)
                            <div wire:key="ord-{{ $order->id }}" class="flex flex-wrap items-center justify-between gap-4 py-4">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-sm font-semibold text-sui-ink">{{ $order->invoice_number }}</span>
                                        <span class="font-mono text-2xs text-sui-muted">{{ $order->order_number }}</span>
                                        <span @class([
                                            'sui-chip-success' => $order->status === \App\Enums\OrderStatus::Paid,
                                            'sui-chip-warning' => in_array($order->status, [\App\Enums\OrderStatus::Pending, \App\Enums\OrderStatus::Processing], true),
                                            'sui-chip-danger' => in_array($order->status, [\App\Enums\OrderStatus::Failed, \App\Enums\OrderStatus::Refunded, \App\Enums\OrderStatus::Cancelled], true),
                                        ])>
                                            {{ $order->status->label() }}
                                        </span>
                                    </div>
                                    <p class="mt-1 text-xs text-sui-body">
                                        {{ $order->items->pluck('product_name')->implode(', ') }}
                                    </p>
                                    <p class="mt-1 font-mono text-2xs text-sui-muted">
                                        {{ $order->created_at?->isoFormat('lll') }}
                                        &middot; {{ $order->purchase_flow->label() }}
                                        &middot; <strong class="text-sui-ink">{{ $order->formattedTotal() }} {{ $order->currency }}</strong>
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($order->isPayable())
                                        <a
                                            href="{{ route('checkout.order', $order) }}"
                                            wire:navigate
                                            class="sui-focus inline-flex items-center rounded-md bg-sui-accent px-3.5 py-1.5 text-xs font-semibold text-sui-ink-on-accent"
                                        >
                                            {{ __('Complete payment') }}
                                        </a>

                                        <button
                                            type="button"
                                            wire:click="cancelPendingOrder({{ $order->id }})"
                                            class="sui-focus rounded-md border border-sui-hairline px-3 py-1.5 text-xs text-sui-muted hover:text-red-500"
                                        >
                                            {{ __('Cancel') }}
                                        </button>
                                    @endif

                                    <a
                                        href="{{ route('orders.invoice', $order) }}"
                                        class="sui-focus inline-flex items-center rounded-md border border-sui-hairline px-3 py-1.5 text-xs font-medium text-sui-body hover:text-sui-ink"
                                    >
                                        {{ __('View invoice') }}
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-app.ui.section>
        @else
            <x-app.ui.section title="Saved for later" icon="bookmark">
                @if ($this->savedItems->isEmpty())
                    <x-app.ui.empty-state
                        icon="bookmark"
                        title="No saved packages"
                        description="Bookmark packages in the Marketplace to review or purchase them later."
                    />
                @else
                    <div class="divide-y divide-sui-hairline">
                        @foreach ($this->savedItems as $item)
                            <div wire:key="saved-lib-{{ $item->id }}" class="flex flex-wrap items-center justify-between gap-4 py-4">
                                <div>
                                    <a href="{{ route('marketplace.show', $item->product->slug) }}" wire:navigate class="text-sm font-semibold text-sui-ink hover:underline">
                                        {{ $item->product->name }}
                                    </a>
                                    <p class="mt-0.5 text-xs text-sui-muted">{{ $item->product->formattedPrice() }} &middot; v{{ $item->product->version }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('checkout.index', ['product' => $item->product->slug]) }}" wire:navigate class="rounded-md bg-sui-accent px-3 py-1.5 text-xs font-semibold text-sui-ink-on-accent">
                                        {{ __('Buy now') }}
                                    </a>
                                    <button type="button" wire:click="removeSaved({{ $item->id }})" class="text-xs text-red-500 hover:underline">
                                        {{ __('Remove') }}
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-app.ui.section>
        @endif
    </x-app.ui.body>
</div>
