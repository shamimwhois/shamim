<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $order->invoice_number }} — {{ $brandName }}</title>
    @if (! $isDownload)
        <script>
            (function () {
                try {
                    var t = localStorage.getItem('devfolio_theme');
                    var dark = t === 'dark' || (!t && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                } catch (e) {}
            })();
        </script>
        @vite(['resources/css/app.css'])
    @else
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #1c1917; background: #ffffff; margin: 0; padding: 32px; }
            .invoice-wrap { max-width: 820px; margin: 0 auto; border: 1px solid #e7e5e4; border-radius: 10px; padding: 40px; }
            table { width: 100%; border-collapse: collapse; margin-top: 24px; }
            th, td { padding: 12px 8px; border-bottom: 1px solid #e7e5e4; text-align: left; font-size: 14px; }
            th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #78716c; }
            .num { text-align: right; font-variant-numeric: tabular-nums; font-family: ui-monospace, SFMono-Regular, monospace; }
            .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; border: 1px solid #d6d3d1; }
            .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 28px; }
            .totals { max-width: 280px; margin-left: auto; margin-top: 20px; }
            .totals-row { display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; }
            .totals-final { border-top: 2px solid #1c1917; font-weight: 700; font-size: 16px; margin-top: 8px; padding-top: 10px; }
            .no-print { display: none !important; }
        </style>
    @endif
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #ffffff !important; color: #111827 !important; }
            .sheet-3d { box-shadow: none !important; border-color: #d6d3d1 !important; }
        }
    </style>
</head>
<body class="min-h-screen bg-ink-50 text-ink-900 antialiased dark:bg-ink-950 dark:text-ink-50">
    <div class="mx-auto max-w-4xl px-5 py-10 sm:px-8">
        @if (! $isDownload)
            <div class="no-print mb-6 flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('dashboard.orders') }}" class="font-mono text-xs text-signal-700 hover:underline dark:text-signal-400">
                    &larr; {{ __('Back to my orders & library') }}
                </a>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($order->isPayable())
                        <a
                            href="{{ route('checkout.order', $order) }}"
                            class="inline-flex min-h-9 items-center rounded-md bg-signal-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950"
                        >
                            {{ __('Complete payment') }}
                        </a>
                    @endif

                    <a
                        href="{{ route('orders.invoice.download', $order) }}"
                        class="inline-flex min-h-9 items-center rounded-md border border-ink-300 bg-white px-3.5 py-1.5 text-xs font-medium text-ink-800 hover:border-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100"
                    >
                        {{ __('Download invoice') }}
                    </a>

                    <button
                        type="button"
                        onclick="window.print()"
                        class="inline-flex min-h-9 items-center rounded-md border border-ink-300 bg-white px-3.5 py-1.5 text-xs font-medium text-ink-800 hover:border-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100"
                    >
                        {{ __('Print / Save PDF') }}
                    </button>
                </div>
            </div>

            @if (session('status'))
                <div class="no-print mb-6 rounded-lg border border-signal-300 bg-signal-50 px-4 py-3 text-sm text-signal-900 dark:border-signal-800 dark:bg-signal-950/40 dark:text-signal-200">
                    {{ session('status') }}
                </div>
            @endif
        @endif

        <main class="invoice-wrap sheet-3d rounded-xl border border-ink-200 bg-white p-8 sm:p-10 dark:border-ink-800 dark:bg-ink-900">
            {{-- Header --}}
            <div class="flex flex-wrap items-start justify-between gap-6 border-b border-ink-200 pb-6 dark:border-ink-800">
                <div>
                    <p class="font-mono text-xs font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                        {{ $seller['business_name'] ?? $brandName }}
                    </p>
                    <h1 class="mt-2 text-2xl font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                        {{ __('Invoice') }} {{ $order->invoice_number }}
                    </h1>
                    <p class="mt-1 font-mono text-xs text-ink-500 dark:text-ink-400">
                        {{ __('Order') }} {{ $order->order_number }} &middot; {{ __('Issued') }} {{ $order->created_at?->isoFormat('ll') }}
                    </p>
                </div>

                <div class="text-left sm:text-right">
                    <span @class([
                        'badge inline-flex items-center rounded-full border px-3 py-1 font-mono text-xs font-semibold uppercase tracking-wider',
                        'border-signal-300 bg-signal-50 text-signal-800 dark:border-signal-700 dark:bg-signal-950/60 dark:text-signal-300' => $order->status === \App\Enums\OrderStatus::Paid,
                        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300' => in_array($order->status, [\App\Enums\OrderStatus::Pending, \App\Enums\OrderStatus::Processing], true),
                        'border-red-300 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300' => in_array($order->status, [\App\Enums\OrderStatus::Failed, \App\Enums\OrderStatus::Refunded, \App\Enums\OrderStatus::Cancelled], true),
                    ])>
                        {{ $order->status->label() }}
                    </span>

                    @if ($order->paid_at)
                        <p class="mt-2 font-mono text-2xs text-ink-500 dark:text-ink-400">
                            {{ __('Paid on') }} {{ $order->paid_at->isoFormat('lll') }}
                        </p>
                    @elseif ($order->expires_at && $order->isPayable())
                        <p class="mt-2 font-mono text-2xs text-ink-500 dark:text-ink-400">
                            {{ __('Due by') }} {{ $order->expires_at->isoFormat('ll') }}
                        </p>
                    @endif
                </div>
            </div>

            {{-- Seller & Customer Blocks --}}
            <div class="grid-2 mt-8 grid gap-6 sm:grid-cols-2">
                <div>
                    <p class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('From') }}</p>
                    <p class="mt-2 text-sm font-semibold text-ink-900 dark:text-ink-50">{{ $seller['business_name'] ?? $brandName }}</p>
                    @if (! empty($seller['address']))
                        <p class="mt-1 text-xs text-ink-600 dark:text-ink-400">{{ $seller['address'] }}</p>
                    @endif
                    @if (! empty($seller['email']))
                        <p class="mt-0.5 text-xs text-ink-600 dark:text-ink-400">{{ $seller['email'] }}</p>
                    @endif
                    @if (! empty($seller['tax_id']))
                        <p class="mt-1 font-mono text-2xs text-ink-500 dark:text-ink-400">{{ __('Tax ID:') }} {{ $seller['tax_id'] }}</p>
                    @endif
                </div>

                <div>
                    <p class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('Bill to') }}</p>
                    <p class="mt-2 text-sm font-semibold text-ink-900 dark:text-ink-50">{{ $order->billing_name }}</p>
                    @if (filled($order->billing_company))
                        <p class="mt-0.5 text-xs text-ink-700 dark:text-ink-300">{{ $order->billing_company }}</p>
                    @endif
                    <p class="mt-0.5 text-xs text-ink-600 dark:text-ink-400">{{ $order->billing_email }}</p>
                    @if (filled($order->billing_address))
                        <p class="mt-0.5 text-xs text-ink-600 dark:text-ink-400">{{ $order->billing_address }}</p>
                    @endif
                </div>
            </div>

            {{-- Line Items --}}
            <div class="mt-8 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-ink-200 font-mono text-2xs uppercase tracking-widest text-ink-500 dark:border-ink-800 dark:text-ink-400">
                            <th class="py-3 pr-4">{{ __('Package & license') }}</th>
                            <th class="py-3 px-4">{{ __('Version') }}</th>
                            <th class="num py-3 pl-4 text-right">{{ __('Amount') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100 dark:divide-ink-800">
                        @foreach ($order->items as $item)
                            <tr>
                                <td class="py-4 pr-4">
                                    <p class="font-medium text-ink-900 dark:text-ink-50">{{ $item->product_name }}</p>
                                    <p class="mt-0.5 font-mono text-2xs text-ink-500 dark:text-ink-400">{{ $item->license_type->label() }}</p>
                                </td>
                                <td class="py-4 px-4 font-mono text-xs text-ink-600 dark:text-ink-400">v{{ $item->product_version }}</td>
                                <td class="num py-4 pl-4 text-right font-mono tabular-nums text-ink-900 dark:text-ink-50">
                                    {{ $item->formattedLineTotal($order->currency) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Totals --}}
            <div class="totals mt-6 ml-auto max-w-xs space-y-2 text-sm">
                <div class="totals-row flex justify-between">
                    <span class="text-ink-600 dark:text-ink-400">{{ __('Subtotal') }}</span>
                    <span class="num font-mono tabular-nums text-ink-900 dark:text-ink-50">{{ $order->formattedSubtotal() }}</span>
                </div>
                <div class="totals-row flex justify-between">
                    <span class="text-ink-600 dark:text-ink-400">{{ __('Tax') }} ({{ $order->taxRatePercent() }})</span>
                    <span class="num font-mono tabular-nums text-ink-900 dark:text-ink-50">{{ $order->formattedTax() }}</span>
                </div>
                <div class="totals-row totals-final flex justify-between border-t border-ink-300 pt-3 font-semibold dark:border-ink-700">
                    <span class="text-ink-900 dark:text-ink-50">{{ __('Total') }} ({{ $order->currency }})</span>
                    <span class="num font-mono text-base tabular-nums text-ink-900 dark:text-ink-50">{{ $order->formattedTotal() }}</span>
                </div>
            </div>

            {{-- Payment & License Delivery --}}
            @if ($order->payments->isNotEmpty())
                <div class="mt-8 border-t border-ink-200 pt-6 dark:border-ink-800">
                    <p class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('Payment record') }}</p>
                    @foreach ($order->payments->take(2) as $p)
                        <p class="mt-2 font-mono text-xs text-ink-700 dark:text-ink-300">
                            {{ strtoupper($p->gateway_driver) }} ({{ $p->mode }}) &middot; {{ $p->status->label() }}
                            @if ($p->provider_reference)
                                &middot; Ref: {{ $p->provider_reference }}
                            @endif
                            @if ($p->manual_reference)
                                &middot; TxID: {{ $p->manual_reference }}
                            @endif
                        </p>
                    @endforeach
                </div>
            @endif

            @if ($order->isPaid() && $order->entitlements->isNotEmpty())
                <div class="mt-6 rounded-lg border border-signal-300 bg-signal-50/60 p-5 dark:border-signal-800 dark:bg-signal-950/30">
                    <p class="font-mono text-2xs font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                        {{ __('Issued licenses & downloads') }}
                    </p>
                    <ul class="mt-3 space-y-3">
                        @foreach ($order->entitlements as $entitlement)
                            <li class="flex flex-wrap items-center justify-between gap-3 text-xs">
                                <div>
                                    <span class="font-semibold text-ink-900 dark:text-ink-50">{{ $entitlement->product->name }}</span>
                                    <span class="ml-2 font-mono text-signal-800 dark:text-signal-300">{{ $entitlement->license_key }}</span>
                                </div>
                                @if (! $isDownload && $entitlement->isActive() && $entitlement->product->hasArtifact())
                                    <a href="{{ route('downloads.show', $entitlement) }}" class="no-print rounded-md bg-signal-600 px-3 py-1.5 font-semibold text-white hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950">
                                        {{ __('Download archive') }}
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (! empty($seller['footer_note']))
                <p class="mt-8 border-t border-ink-100 pt-5 text-xs leading-relaxed text-ink-500 dark:border-ink-800 dark:text-ink-400">
                    {{ $seller['footer_note'] }}
                </p>
            @endif
        </main>
    </div>
</body>
</html>
