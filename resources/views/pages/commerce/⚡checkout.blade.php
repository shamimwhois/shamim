<?php

use App\Actions\Commerce\CreateOrder;
use App\Actions\Commerce\InitiatePayment;
use App\Enums\PurchaseFlow;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\SiteSettings;
use App\Support\Money;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Checkout')] class extends Component
{
    #[Url(except: '')]
    public string $product = '';

    #[Locked]
    public ?Order $existingOrder = null;

    public string $billingName = '';

    public string $billingEmail = '';

    public string $billingCompany = '';

    public string $billingAddress = '';

    public string $billingPhone = '';

    public string $notes = '';

    public string $selectedGateway = '';

    public string $manualSender = '';

    public string $manualReference = '';

    public function mount(?Order $order = null): void
    {
        app(Seo::class)->set([
            'title' => 'Checkout',
            'noindex' => true,
        ]);

        $user = auth()->user();

        if ($order !== null && $order->exists) {
            if ($order->isPaid()) {
                Gate::authorize('view', $order);
                $this->redirectRoute('orders.invoice', $order);

                return;
            }

            Gate::authorize('pay', $order);

            $this->existingOrder = $order->load(['items.product', 'payments']);
            $this->billingName = $order->billing_name;
            $this->billingEmail = $order->billing_email;
            $this->billingCompany = (string) ($order->billing_company ?? '');
            $this->billingAddress = (string) ($order->billing_address ?? '');
            $this->notes = (string) ($order->notes ?? '');
        } else {
            $this->billingName = $user->name;
            $this->billingEmail = $user->email;
        }

        $firstGateway = $this->availableGateways->first();

        if ($firstGateway !== null) {
            $this->selectedGateway = $firstGateway->driver;
        }
    }

    public function hydrate(): void
    {
        $this->existingOrder?->loadMissing(['items.product', 'payments']);
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function checkoutProducts(): Collection
    {
        if ($this->existingOrder !== null) {
            return $this->existingOrder->items->pluck('product')->filter()->values();
        }

        if ($this->product !== '') {
            $single = Product::query()->published()->with('seller:id,name,role')->where('slug', $this->product)->first();

            return $single !== null ? collect([$single]) : collect();
        }

        return auth()->user()->cartItems()
            ->where('list_type', CartItem::LIST_CART)
            ->with('product.seller:id,name,role')
            ->get()
            ->pluck('product')
            ->filter(fn (?Product $p): bool => $p !== null && $p->isPublished())
            ->values();
    }

    #[Computed]
    public function currency(): string
    {
        if ($this->existingOrder !== null) {
            return $this->existingOrder->currency;
        }

        $paid = $this->checkoutProducts->first(fn (Product $p): bool => ! $p->isFree());

        return ($paid ?? $this->checkoutProducts->first())?->currency ?? app(SiteSettings::class)->defaultCurrency();
    }

    #[Computed]
    public function subtotalCents(): int
    {
        if ($this->existingOrder !== null) {
            return $this->existingOrder->subtotal_cents;
        }

        return (int) $this->checkoutProducts->sum(fn (Product $p): int => $p->isFree() ? 0 : $p->price_cents);
    }

    #[Computed]
    public function taxCents(): int
    {
        if ($this->existingOrder !== null) {
            return $this->existingOrder->tax_cents;
        }

        $bps = app(SiteSettings::class)->taxRateBps();

        return $this->subtotalCents > 0 ? (int) round(($this->subtotalCents * $bps) / 10000) : 0;
    }

    #[Computed]
    public function totalCents(): int
    {
        if ($this->existingOrder !== null) {
            return $this->existingOrder->total_cents;
        }

        return $this->subtotalCents + $this->taxCents;
    }

    /**
     * @return Collection<int, PaymentGateway>
     */
    #[Computed]
    public function availableGateways(): Collection
    {
        return app(PaymentGatewayManager::class)->availableForCurrency($this->currency);
    }

    #[Computed]
    public function activeGatewayModel(): ?PaymentGateway
    {
        return $this->availableGateways->firstWhere('driver', $this->selectedGateway);
    }

    public function payNow(CreateOrder $createOrder, InitiatePayment $initiatePayment): void
    {
        if ($this->existingOrder !== null) {
            Gate::authorize('pay', $this->existingOrder);
        }

        $rules = [
            'billingName' => ['required', 'string', 'max:160'],
            'billingEmail' => ['required', 'email', 'max:255'],
            'billingCompany' => ['nullable', 'string', 'max:160'],
            'billingAddress' => ['nullable', 'string', 'max:300'],
            'billingPhone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        if ($this->totalCents > 0) {
            $rules['selectedGateway'] = ['required', 'string'];

            if ($this->selectedGateway === 'sslcommerz') {
                $rules['billingPhone'] = ['required', 'string', 'min:7', 'max:30'];
            }

            if ($this->selectedGateway === 'manual') {
                $rules['manualSender'] = ['required', 'string', 'max:120'];
                $rules['manualReference'] = ['required', 'string', 'max:120'];
            }
        }

        $this->validate($rules);

        $order = $this->resolveOrCreateOrder($createOrder, $this->product !== '' ? PurchaseFlow::Direct : PurchaseFlow::Cart);

        if ($order->isPaid()) {
            $this->redirectRoute('orders.invoice', $order);

            return;
        }

        $initiated = $initiatePayment->handle($order, $this->selectedGateway, [
            'billing_phone' => $this->billingPhone,
            'manual_sender' => $this->manualSender,
            'manual_reference' => $this->manualReference,
        ]);

        $result = $initiated['result'];

        if ($result->status === 'failed') {
            $this->addError('selectedGateway', $result->message ?? __('Payment could not be initiated.'));

            return;
        }

        if ($result->status === 'redirect' && $result->redirectUrl !== null) {
            $this->redirect($result->redirectUrl);

            return;
        }

        if ($result->status === 'pending_review') {
            Flux::toast(variant: 'success', text: __('Payment reference submitted for verification.'));
            $this->redirectRoute('orders.invoice', $order);

            return;
        }

        Flux::toast(variant: 'success', text: __('Payment complete!'));
        $this->redirectRoute('orders.invoice', $order);
    }

    public function payLater(CreateOrder $createOrder): void
    {
        if ($this->existingOrder !== null) {
            abort(403, __('An invoice has already been issued for this order.'));
        }

        $this->validate([
            'billingName' => ['required', 'string', 'max:160'],
            'billingEmail' => ['required', 'email', 'max:255'],
            'billingCompany' => ['nullable', 'string', 'max:160'],
            'billingAddress' => ['nullable', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $order = $this->resolveOrCreateOrder($createOrder, PurchaseFlow::PayLater);

        Flux::toast(variant: 'success', text: __('Invoice :inv issued. Pay anytime before expiry.', ['inv' => $order->invoice_number]));
        $this->redirectRoute('orders.invoice', $order);
    }

    private function resolveOrCreateOrder(CreateOrder $createOrder, PurchaseFlow $flow): Order
    {
        if ($this->existingOrder !== null) {
            Gate::authorize('pay', $this->existingOrder);

            $this->existingOrder->update([
                'billing_name' => $this->billingName,
                'billing_email' => $this->billingEmail,
                'billing_company' => $this->billingCompany !== '' ? $this->billingCompany : null,
                'billing_address' => $this->billingAddress !== '' ? $this->billingAddress : null,
                'notes' => $this->notes !== '' ? $this->notes : null,
            ]);

            return $this->existingOrder->refresh();
        }

        $order = $createOrder->handle(
            auth()->user(),
            $this->checkoutProducts,
            $flow,
            [
                'billing_name' => $this->billingName,
                'billing_email' => $this->billingEmail,
                'billing_company' => $this->billingCompany,
                'billing_address' => $this->billingAddress,
                'notes' => $this->notes,
            ],
            clearCart: $this->product === '',
        );

        $this->existingOrder = $order;

        return $order;
    }
}; ?>

<div class="shell py-14 lg:py-18">
    <div class="flex flex-wrap items-end justify-between gap-4 border-b border-ink-200 pb-6 dark:border-ink-800">
        <div>
            <p class="font-mono text-2xs uppercase tracking-widest text-signal-700 dark:text-signal-400">
                {{ $existingOrder ? __('Resume payment · ').$existingOrder->order_number : __('Secure checkout') }}
            </p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tightest text-ink-900 dark:text-ink-50">
                {{ $existingOrder ? __('Complete your order') : __('Checkout & invoice details') }}
            </h1>
        </div>
        <a href="{{ route('marketplace.index') }}" wire:navigate class="font-mono text-xs text-signal-700 hover:underline dark:text-signal-400">
            &larr; {{ __('Marketplace') }}
        </a>
    </div>

    @if (session('error'))
        <div role="alert" class="mt-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200">
            {{ session('error') }}
        </div>
    @endif

    @if ($this->checkoutProducts->isEmpty() && $existingOrder === null)
        <div class="card-surface mt-10 p-10 text-center">
            <p class="text-sm text-ink-600 dark:text-ink-400">{{ __('No packages selected for checkout.') }}</p>
            <a href="{{ route('marketplace.index') }}" wire:navigate class="mt-4 inline-flex rounded-md bg-signal-600 px-4 py-2 text-xs font-semibold text-white dark:bg-signal-500 dark:text-ink-950">
                {{ __('Browse packages') }}
            </a>
        </div>
    @else
        <div class="mt-10 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_23rem]">
            <form wire:submit="payNow" class="space-y-8">
                @error('products')
                    <div role="alert" class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200">
                        {{ $message }}
                    </div>
                @enderror

                {{-- Billing Details --}}
                <section class="card-surface p-6">
                    <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                        {{ __('1. Customer & invoice billing details') }}
                    </h2>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="billing-name" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Full name') }}</label>
                            <input id="billing-name" type="text" wire:model="billingName" required class="focus-ring mt-1.5 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-50" />
                            @error('billingName') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="billing-email" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Billing email') }}</label>
                            <input id="billing-email" type="email" wire:model="billingEmail" required class="focus-ring mt-1.5 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-50" />
                            @error('billingEmail') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="billing-company" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Company (optional)') }}</label>
                            <input id="billing-company" type="text" wire:model="billingCompany" placeholder="{{ __('Shown on your invoice') }}" class="focus-ring mt-1.5 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-50" />
                        </div>

                        <div>
                            <label for="billing-address" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Billing address (optional)') }}</label>
                            <input id="billing-address" type="text" wire:model="billingAddress" placeholder="{{ __('City, Country') }}" class="focus-ring mt-1.5 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-50" />
                        </div>

                        <div class="sm:col-span-2">
                            <label for="billing-phone" class="block text-xs font-medium text-ink-700 dark:text-ink-300">
                                {{ $selectedGateway === 'sslcommerz' ? __('Phone number (required for SSLCommerz)') : __('Phone number (optional)') }}
                            </label>
                            <input id="billing-phone" type="tel" wire:model="billingPhone" @required($selectedGateway === 'sslcommerz') placeholder="{{ __('+880... or international phone') }}" class="focus-ring mt-1.5 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-50" />
                            @error('billingPhone') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </section>

                {{-- Payment Gateway Selector --}}
                @if ($this->totalCents > 0)
                    <section class="card-surface p-6">
                        <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                            {{ __('2. Payment method') }}
                        </h2>

                        @if ($this->availableGateways->isEmpty())
                            <div class="mt-4 rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                                {{ __('No payment gateways are currently configured and enabled for :currency. Once the administrator adds real provider credentials in Admin Console, checkout methods will appear here automatically. You can still generate an invoice now and complete payment later.', ['currency' => $this->currency]) }}
                            </div>
                        @else
                            <div class="mt-4 space-y-2.5">
                                @foreach ($this->availableGateways as $gw)
                                    <label
                                        wire:key="gw-opt-{{ $gw->driver }}"
                                        @class([
                                            'flex cursor-pointer items-start gap-3 rounded-lg border p-4 transition-colors',
                                            'border-signal-600 bg-signal-50/50 dark:border-signal-500 dark:bg-signal-950/30' => $selectedGateway === $gw->driver,
                                            'border-ink-200 hover:border-ink-400 dark:border-ink-800 dark:hover:border-ink-600' => $selectedGateway !== $gw->driver,
                                        ])
                                    >
                                        <input
                                            type="radio"
                                            wire:model.live="selectedGateway"
                                            value="{{ $gw->driver }}"
                                            class="mt-1 accent-signal-600"
                                        />
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-sm font-semibold text-ink-900 dark:text-ink-50">{{ $gw->display_name }}</span>
                                                <span class="rounded border border-ink-200 px-1.5 py-0.5 font-mono text-2xs uppercase text-ink-500 dark:border-ink-700 dark:text-ink-400">
                                                    {{ $gw->mode === 'live' ? __('Live') : __('Provider Test') }}
                                                </span>
                                            </div>
                                            @if (filled($gw->description))
                                                <p class="mt-1 text-xs leading-relaxed text-ink-600 dark:text-ink-400">{{ $gw->description }}</p>
                                            @endif
                                        </div>
                                    </label>
                                @endforeach
                            </div>

                            @if ($selectedGateway === 'manual' && $this->activeGatewayModel)
                                <div class="mt-5 rounded-lg border border-ink-200 bg-ink-50 p-4 dark:border-ink-800 dark:bg-ink-900/60">
                                    <p class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                                        {{ __('Transfer instructions') }}
                                    </p>
                                    <p class="mt-2 whitespace-pre-line text-xs leading-relaxed text-ink-700 dark:text-ink-300">
                                        {{ $this->activeGatewayModel->publicValue('instructions', 'Transfer the exact invoice total and provide your Transaction ID below.') }}
                                    </p>

                                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label for="manual-sender" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Sender account / phone number') }}</label>
                                            <input id="manual-sender" type="text" wire:model="manualSender" placeholder="+88017..." class="focus-ring mt-1 w-full rounded-md border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-50" />
                                            @error('manualSender') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                                        </div>
                                        <div>
                                            <label for="manual-ref" class="block text-xs font-medium text-ink-700 dark:text-ink-300">{{ __('Transaction ID (TxID)') }}</label>
                                            <input id="manual-ref" type="text" wire:model="manualReference" placeholder="TXN8A9B2C1" class="focus-ring mt-1 w-full rounded-md border border-ink-200 bg-white px-3 py-2 font-mono text-sm text-ink-900 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-50" />
                                            @error('manualReference') <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                                        </div>
                                    </div>
                                </div>
                            @endif

                            @error('selectedGateway')
                                <p role="alert" class="mt-3 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        @endif
                    </section>
                @endif

                <div class="flex flex-wrap items-center gap-3">
                    @if ($this->totalCents === 0 || $this->availableGateways->isNotEmpty())
                        <button
                            type="submit"
                            class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md bg-signal-600 px-6 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                        >
                            @if ($this->totalCents === 0)
                                {{ __('Complete free order') }}
                            @elseif ($selectedGateway === 'manual')
                                {{ __('Submit payment proof') }}
                            @else
                                {{ __('Pay :total now', ['total' => Money::format($this->totalCents, $this->currency)]) }}
                            @endif
                        </button>
                    @endif

                    @if ($this->totalCents > 0 && $existingOrder === null)
                        <button
                            type="button"
                            wire:click="payLater"
                            class="focus-ring inline-flex min-h-11 items-center rounded-md border border-ink-300 px-5 py-2.5 text-sm font-medium text-ink-800 transition-colors hover:border-signal-600 dark:border-ink-700 dark:text-ink-100"
                        >
                            {{ __('Generate invoice & pay later') }}
                        </button>
                    @endif
                </div>
            </form>

            {{-- Order Breakdown Sidebar --}}
            <aside class="card-surface p-6">
                <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                    {{ __('Order summary') }}
                </h2>

                <ul class="mt-4 divide-y divide-ink-100 dark:divide-ink-800">
                    @if ($existingOrder !== null)
                        @foreach ($existingOrder->items as $item)
                            <li class="flex items-start justify-between gap-3 py-3 text-sm">
                                <div>
                                    <p class="font-medium text-ink-900 dark:text-ink-50">{{ $item->product_name }}</p>
                                    <p class="font-mono text-2xs text-ink-500 dark:text-ink-400">v{{ $item->product_version }} &middot; {{ $item->license_type->label() }}</p>
                                </div>
                                <span class="font-mono tabular-nums text-ink-900 dark:text-ink-50">{{ $item->formattedLineTotal($existingOrder->currency) }}</span>
                            </li>
                        @endforeach
                    @else
                        @foreach ($this->checkoutProducts as $prod)
                            <li class="flex items-start justify-between gap-3 py-3 text-sm">
                                <div>
                                    <p class="font-medium text-ink-900 dark:text-ink-50">{{ $prod->name }}</p>
                                    <p class="font-mono text-2xs text-ink-500 dark:text-ink-400">v{{ $prod->version }} &middot; {{ $prod->license_type->label() }}</p>
                                </div>
                                <span class="font-mono tabular-nums text-ink-900 dark:text-ink-50">{{ $prod->formattedPrice() }}</span>
                            </li>
                        @endforeach
                    @endif
                </ul>

                <dl class="mt-4 space-y-2 border-t border-ink-200 pt-4 text-sm dark:border-ink-800">
                    <div class="flex justify-between">
                        <dt class="text-ink-600 dark:text-ink-400">{{ __('Subtotal') }}</dt>
                        <dd class="font-mono tabular-nums text-ink-900 dark:text-ink-50">{{ Money::format($this->subtotalCents, $this->currency) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-ink-600 dark:text-ink-400">{{ __('Tax') }}</dt>
                        <dd class="font-mono tabular-nums text-ink-900 dark:text-ink-50">{{ Money::format($this->taxCents, $this->currency) }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-ink-200 pt-3 font-semibold dark:border-ink-800">
                        <dt class="text-ink-900 dark:text-ink-50">{{ __('Total due') }}</dt>
                        <dd class="font-mono text-lg tabular-nums text-ink-900 dark:text-ink-50">{{ Money::formatWithCode($this->totalCents, $this->currency) }}</dd>
                    </div>
                </dl>

                <p class="mt-4 text-xs leading-relaxed text-ink-500 dark:text-ink-400">
                    {{ __('Prices are calculated authoritatively on the server. Invoices lock your pricing and license terms immediately upon creation.') }}
                </p>
            </aside>
        </div>
    @endif
</div>
