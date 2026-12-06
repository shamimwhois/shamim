<?php

use App\Actions\Commerce\FulfillOrder;
use App\Actions\Commerce\RefundOrder;
use App\Enums\AccountPermission;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Support\Money;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin.dashboard')] #[Title('Orders & Invoices')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::ViewAnySales), 403);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Orders & Invoices',
            'noindex' => true,
        ]);
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return array{total: int, paid: int, awaiting: int, gross_cents: int}
     */
    #[Computed]
    public function summary(): array
    {
        /** @var object{total: int|string|null, paid: int|string|null, awaiting: int|string|null, gross: int|string|null}|null $row */
        $row = Order::query()->toBase()->selectRaw(
            'COUNT(*) as total, '
            ."SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid, "
            ."SUM(CASE WHEN status IN ('pending', 'processing') THEN 1 ELSE 0 END) as awaiting, "
            ."COALESCE(SUM(CASE WHEN status = 'paid' THEN total_cents ELSE 0 END), 0) as gross"
        )->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'paid' => (int) ($row->paid ?? 0),
            'awaiting' => (int) ($row->awaiting ?? 0),
            'gross_cents' => (int) ($row->gross ?? 0),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        return Order::query()
            ->with(['buyer:id,name,email', 'items:id,order_id,product_name', 'latestPayment'])
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->latest('id')
            ->paginate(15);
    }

    public function approveManualPayment(int $orderId, FulfillOrder $fulfillOrder): void
    {
        $order = Order::query()->with('latestPayment')->findOrFail($orderId);

        if ($order->status !== OrderStatus::Processing && $order->status !== OrderStatus::Pending) {
            return;
        }

        $payment = $order->latestPayment;
        $fulfillOrder->handle($order, $payment, auth()->id());

        unset($this->orders, $this->summary);
        Flux::toast(variant: 'success', text: __('Order :num verified and license issued.', ['num' => $order->order_number]));
    }

    public function rejectManualPayment(int $orderId): void
    {
        $order = Order::query()->with('latestPayment')->findOrFail($orderId);

        if ($order->status !== OrderStatus::Processing && $order->status !== OrderStatus::Pending) {
            Flux::toast(variant: 'danger', text: __('Only pending or processing orders can be rejected.'));

            return;
        }

        if ($order->latestPayment !== null && $order->latestPayment->status === PaymentStatus::PendingReview) {
            $order->latestPayment->forceFill([
                'status' => PaymentStatus::Failed,
                'failure_reason' => 'Transaction ID could not be verified by administrator.',
                'verified_by' => auth()->id(),
            ])->save();
        }

        $order->forceFill(['status' => OrderStatus::Failed])->save();

        unset($this->orders, $this->summary);
        Flux::toast(variant: 'success', text: __('Manual payment rejected. Customer can resubmit or switch gateway.'));
    }

    public function refundOrder(int $orderId, RefundOrder $refundOrder): void
    {
        $order = Order::query()->findOrFail($orderId);
        Gate::authorize('refund', $order);

        $refundOrder->handle($order, auth()->user(), 'Refund processed via Admin Console');

        unset($this->orders, $this->summary);
        Flux::toast(variant: 'success', text: __('Order :num refunded and entitlements revoked.', ['num' => $order->order_number]));
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Admin Console"
        title="Orders & Invoices"
        description="Verify manual transfers, inspect sequential invoices, and process refunds with automatic license revocation."
        :breadcrumbs="[['label' => 'Admin Console', 'href' => route('admin.dashboard')], ['label' => 'Orders & Invoices']]"
    />

    <x-app.ui.body>
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <x-app.ui.stat label="Total orders" :value="$this->summary['total']" icon="receipt-percent" tone="primary" />
            <x-app.ui.stat label="Paid orders" :value="$this->summary['paid']" icon="check-circle" tone="success" />
            <x-app.ui.stat label="Pending / Review" :value="$this->summary['awaiting']" icon="clock" :tone="$this->summary['awaiting'] > 0 ? 'warning' : 'secondary'" />
            <x-app.ui.stat label="Settled volume" :value="Money::format($this->summary['gross_cents'], app(\App\Services\SiteSettings::class)->defaultCurrency())" icon="banknotes" tone="info" />
        </div>

        <div class="flex flex-wrap gap-1.5">
            @foreach (['' => 'All', 'processing' => 'Awaiting verification', 'pending' => 'Pending payment', 'paid' => 'Paid', 'refunded' => 'Refunded', 'failed' => 'Failed'] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('status', '{{ $key }}')"
                    @class([
                        'sui-focus rounded-md px-3 py-1.5 text-xs font-medium',
                        'bg-sui-accent text-sui-ink-on-accent' => $status === $key,
                        'border border-sui-hairline bg-sui-surface text-sui-body' => $status !== $key,
                    ])
                >
                    {{ __($label) }}
                </button>
            @endforeach
        </div>

        <x-app.ui.section :padded="false">
            @if ($this->orders->isEmpty())
                <div class="p-8">
                    <x-app.ui.empty-state icon="receipt-percent" title="No orders match this filter" description="Customer orders and generated invoices will appear here." />
                </div>
            @else
                <div class="divide-y divide-sui-hairline">
                    @foreach ($this->orders as $order)
                        <div wire:key="admin-ord-{{ $order->id }}" class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-sm font-semibold text-sui-ink">{{ $order->invoice_number }}</span>
                                    <span class="font-mono text-2xs text-sui-muted">{{ $order->order_number }}</span>
                                    <span @class([
                                        'sui-chip-success' => $order->status === OrderStatus::Paid,
                                        'sui-chip-warning' => in_array($order->status, [OrderStatus::Pending, OrderStatus::Processing], true),
                                        'sui-chip-danger' => in_array($order->status, [OrderStatus::Failed, OrderStatus::Refunded, OrderStatus::Cancelled], true),
                                    ])>
                                        {{ $order->status->label() }}
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-sui-body">
                                    {{ $order->billing_name }} ({{ $order->billing_email }}) &middot; {{ $order->items->pluck('product_name')->implode(', ') }}
                                </p>
                                <p class="mt-1 font-mono text-2xs text-sui-muted">
                                    <strong class="text-sui-ink">{{ $order->formattedTotal() }} {{ $order->currency }}</strong>
                                    &middot; {{ $order->purchase_flow->label() }}
                                    @if ($order->gateway_driver)
                                        &middot; {{ strtoupper($order->gateway_driver) }}
                                    @endif
                                    @if ($order->latestPayment?->manual_reference)
                                        &middot; TxID: <span class="text-sui-ink">{{ $order->latestPayment->manual_reference }}</span> ({{ $order->latestPayment->manual_sender }})
                                    @endif
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                @if ($order->status === OrderStatus::Processing)
                                    <button
                                        type="button"
                                        wire:click="approveManualPayment({{ $order->id }})"
                                        class="sui-focus rounded-md bg-sui-accent px-3 py-1.5 text-xs font-semibold text-sui-ink-on-accent"
                                    >
                                        {{ __('Verify & approve') }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="rejectManualPayment({{ $order->id }})"
                                        class="rounded-md border border-red-300 px-3 py-1.5 text-xs font-medium text-red-600 dark:border-red-900 dark:text-red-400"
                                    >
                                        {{ __('Reject') }}
                                    </button>
                                @endif

                                @if ($order->status->isRefundable() && auth()->user()->hasPermission(AccountPermission::ProcessRefunds))
                                    <button
                                        type="button"
                                        wire:click="refundOrder({{ $order->id }})"
                                        wire:confirm="{{ __('Refund this order and revoke all issued licenses?') }}"
                                        class="rounded-md border border-red-300 px-3 py-1.5 text-xs font-medium text-red-600 dark:border-red-900 dark:text-red-400"
                                    >
                                        {{ __('Refund') }}
                                    </button>
                                @endif

                                <a href="{{ route('orders.invoice', $order) }}" class="rounded-md border border-sui-hairline px-3 py-1.5 text-xs font-medium text-sui-body hover:text-sui-ink">
                                    {{ __('Invoice') }}
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="px-5 pb-5">
                    <x-app.ui.pagination :paginator="$this->orders" label="Orders pagination" />
                </div>
            @endif
        </x-app.ui.section>
    </x-app.ui.body>
</div>
