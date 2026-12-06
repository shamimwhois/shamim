<?php

use App\Enums\AccountPermission;
use App\Enums\OrderStatus;
use App\Enums\RolePlan;
use App\Models\OrderItem;
use App\Support\Money;
use App\Support\Seo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::seller.dashboard')] #[Title('Seller Studio')] class extends Component
{
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::CreateProduct), 403);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Seller Studio',
            'noindex' => true,
        ]);
    }

    public function plan(): RolePlan
    {
        return auth()->user()->plan();
    }

    /**
     * @return array{total: int, published: int}
     */
    #[Computed]
    public function productCounts(): array
    {
        /** @var object{total: int|string|null, published: int|string|null}|null $row */
        $row = auth()->user()->products()
            ->toBase()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = ? AND published_at IS NOT NULL THEN 1 ELSE 0 END) as published', [\App\Enums\ProductStatus::Published->value])
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'published' => (int) ($row->published ?? 0),
        ];
    }

    /**
     * @return array{sales: int, gross_cents: int, commission_cents: int, net_cents: int}
     */
    #[Computed]
    public function earnings(): array
    {
        /** @var object{sales: int|string|null, gross: int|string|null, commission: int|string|null, net: int|string|null}|null $row */
        $row = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.seller_id', auth()->id())
            ->where('orders.status', OrderStatus::Paid->value)
            ->toBase()
            ->selectRaw('COUNT(*) as sales, COALESCE(SUM(order_items.line_total_cents), 0) as gross, COALESCE(SUM(order_items.commission_cents), 0) as commission, COALESCE(SUM(order_items.seller_net_cents), 0) as net')
            ->first();

        return [
            'sales' => (int) ($row->sales ?? 0),
            'gross_cents' => (int) ($row->gross ?? 0),
            'commission_cents' => (int) ($row->commission ?? 0),
            'net_cents' => (int) ($row->net ?? 0),
        ];
    }

    /**
     * @return Collection<int, OrderItem>
     */
    #[Computed]
    public function recentSales(): Collection
    {
        return OrderItem::query()
            ->where('seller_id', auth()->id())
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::Paid->value))
            ->with(['order:id,order_number,invoice_number,currency,billing_name,paid_at'])
            ->latest('id')
            ->limit(8)
            ->get();
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public function entitlements(): array
    {
        $plan = $this->plan();
        $limit = $plan->productListingLimit();
        $commission = $plan->commissionPercent();
        $total = $this->productCounts['total'];

        return [
            [
                'label' => __('Product listings'),
                'value' => $limit === null ? $total.' / '.__('Unlimited') : $total.' / '.$limit,
            ],
            [
                'label' => __('Platform commission'),
                'value' => $commission === null ? __('Not applicable') : number_format($commission, 1).'%',
            ],
            [
                'label' => __('Publishing'),
                'value' => $plan->canSell() ? __('Without review') : __('Not permitted'),
            ],
        ];
    }
}; ?>

@php($defaultCurrency = app(\App\Services\SiteSettings::class)->defaultCurrency())

<div>
    <x-app.ui.body>
        <x-app.ui.welcome-card
            :level="1"
            eyebrow="Seller Studio"
            :title="'Welcome back, '.Str::of(auth()->user()->name)->explode(' ')->first()"
            description="Manage your digital packages, release archives, sales ledger, and plan entitlements."
            icon="building-storefront"
        >
            <x-slot:actions>
                <a
                    href="{{ route('seller.products.create') }}"
                    wire:navigate
                    class="sui-focus inline-flex items-center gap-2 rounded-md bg-white px-4 py-2 text-sm font-semibold text-slate-900 shadow-soft-2 transition duration-150 ease-soft hover:-translate-y-px"
                >
                    <flux:icon name="plus" class="size-4" />
                    {{ __('New package') }}
                </a>
                <a
                    href="{{ route('seller.products.index') }}"
                    wire:navigate
                    class="sui-focus inline-flex items-center gap-2 rounded-md border border-sui-hairline bg-sui-surface px-4 py-2 text-sm font-medium text-sui-ink"
                >
                    {{ __('Manage packages') }}
                </a>
            </x-slot:actions>
        </x-app.ui.welcome-card>

        <section aria-labelledby="seller-metrics-heading">
            <h2 id="seller-metrics-heading" class="sr-only">{{ __('Storefront metrics') }}</h2>
            <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                <x-app.ui.stat
                    label="Published packages"
                    :value="$this->productCounts['published']"
                    :hint="$this->productCounts['total'].' total listed'"
                    icon="cube"
                    tone="primary"
                    :href="route('seller.products.index')"
                />
                <x-app.ui.stat
                    label="Paid sales"
                    :value="$this->earnings['sales']"
                    hint="Settled orders"
                    icon="shopping-bag"
                    tone="success"
                />
                <x-app.ui.stat
                    label="Gross revenue"
                    :value="Money::format($this->earnings['gross_cents'], $defaultCurrency)"
                    :hint="'Commission: '.Money::format($this->earnings['commission_cents'], $defaultCurrency)"
                    icon="banknotes"
                    tone="info"
                />
                <x-app.ui.stat
                    label="Net earnings"
                    :value="Money::format($this->earnings['net_cents'], $defaultCurrency)"
                    hint="After platform fee"
                    icon="chart-bar"
                    tone="primary"
                />
            </div>
        </section>

        <section aria-labelledby="plan-heading">
            <h2 id="plan-heading" class="sr-only">{{ __('Your plan') }}</h2>

            <div class="grid gap-6 xl:grid-cols-3">
                <div class="sui-card p-6">
                    <div class="flex items-center justify-between gap-3">
                        <p class="sui-label">{{ __('Plan') }}</p>
                        <x-app.ui.role-badge size="md" />
                    </div>
                    <p class="mt-4 text-2xl font-semibold tracking-tightest text-sui-ink">
                        {{ $this->plan()->label() }}
                    </p>
                    <p class="mt-2 text-sm leading-normal text-sui-muted">
                        {{ $this->plan()->tagline() }}
                    </p>
                </div>

                <div class="sui-card xl:col-span-2">
                    <div class="border-b border-sui-hairline px-5 py-4">
                        <h3 class="text-sm font-semibold tracking-tight text-sui-ink">{{ __('Entitlements') }}</h3>
                    </div>

                    <dl class="divide-y divide-sui-hairline">
                        @foreach ($this->entitlements() as $entitlement)
                            <div class="flex items-center justify-between gap-4 px-5 py-3">
                                <dt class="text-sm text-sui-body">{{ $entitlement['label'] }}</dt>
                                <dd class="font-mono text-sm font-semibold tabular-nums text-sui-ink">{{ $entitlement['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </section>

        <x-app.ui.section
            title="Recent paid sales"
            description="Settled orders containing your digital packages."
            icon="shopping-bag"
        >
            @if ($this->recentSales->isEmpty())
                <x-app.ui.empty-state
                    icon="shopping-bag"
                    title="No paid sales yet"
                    description="Publish packages in Seller Studio and your settled order ledger will appear here automatically."
                />
            @else
                <div class="divide-y divide-sui-hairline">
                    @foreach ($this->recentSales as $sale)
                        <div class="flex flex-wrap items-center justify-between gap-4 py-3 text-sm">
                            <div>
                                <p class="font-medium text-sui-ink">{{ $sale->product_name }}</p>
                                <p class="font-mono text-2xs text-sui-muted">
                                    {{ $sale->order->invoice_number }} &middot; {{ $sale->order->billing_name }} &middot; {{ $sale->order->paid_at?->diffForHumans() }}
                                </p>
                            </div>
                            <div class="text-right font-mono text-xs tabular-nums">
                                <p class="font-semibold text-sui-ink">{{ Money::format($sale->seller_net_cents, $sale->order->currency) }} net</p>
                                <p class="text-2xs text-sui-muted">{{ Money::format($sale->line_total_cents, $sale->order->currency) }} gross</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-app.ui.section>
    </x-app.ui.body>
</div>
