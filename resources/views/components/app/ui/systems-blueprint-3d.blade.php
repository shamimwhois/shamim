@php
    /**
     * Handcrafted pure-CSS 3D isometric architecture blueprint.
     *
     * Visualizes three real backend strata (Edge/API, Queue/Telemetry, Ledger/DB)
     * in a restrained drafting-board perspective. Hovering, clicking, or keyboard-
     * focusing any stratum lifts it smoothly along +Z and updates the inspector
     * readout. Flattens cleanly under `prefers-reduced-motion: reduce`.
     */
    $layers = [
        [
            'index' => 0,
            'code' => 'L3 · EDGE',
            'title' => 'Meridian API',
            'metric' => '40M req/mo · 190ms p95',
            'stack' => 'Laravel · QueryBudget · OpenTelemetry',
            'detail' => 'CI-enforced query ceilings cut p95 latency from 840ms to 190ms across three product teams.',
        ],
        [
            'index' => 1,
            'code' => 'L2 · QUEUES',
            'title' => 'QueueLens & Horizon',
            'metric' => 'SLO burn-rate alerts',
            'stack' => 'Redis Streams · Horizon · Prometheus',
            'detail' => 'Explicit backpressure budgets and Prometheus telemetry keep background ingestion predictable.',
        ],
        [
            'index' => 2,
            'code' => 'L1 · STORAGE',
            'title' => 'Atlas Ledger Core',
            'metric' => '6h → 11m recon',
            'stack' => 'PostgreSQL · Double-Entry · Row Locks',
            'detail' => 'Append-only double-entry journal projection replaced fragile nightly settlement batches.',
        ],
    ];
@endphp

<div
    x-data="{ active: 0, layers: @js($layers) }"
    class="blueprint-3d-shell rounded-xl border border-ink-200 bg-white/80 p-5 dark:border-ink-800 dark:bg-ink-900/60"
    aria-label="{{ __('Interactive 3D backend architecture stack') }}"
>
    <div class="flex items-center justify-between gap-3 border-b border-ink-200 pb-3 dark:border-ink-800">
        <span class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">
            {{ __('Production topology') }}
        </span>
        <span class="font-mono text-2xs text-signal-700 dark:text-signal-400" x-text="layers[active].code">
            L3 · EDGE
        </span>
    </div>

    {{-- 3D Isometric Stage --}}
    <div class="blueprint-3d-stage relative mx-auto my-6 flex h-56 w-full items-center justify-center">
        <div class="blueprint-3d-stack">
            @foreach ($layers as $layer)
                <button
                    type="button"
                    @mouseenter="active = {{ $layer['index'] }}"
                    @focus="active = {{ $layer['index'] }}"
                    @click="active = {{ $layer['index'] }}"
                    :data-active="active === {{ $layer['index'] }} ? 'true' : 'false'"
                    class="blueprint-3d-plane blueprint-3d-plane--{{ $layer['index'] }} focus-ring text-left"
                >
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-mono text-[10px] font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                            {{ $layer['code'] }}
                        </span>
                        <span class="font-mono text-[10px] tabular-nums text-ink-500 dark:text-ink-400">
                            {{ $layer['metric'] }}
                        </span>
                    </span>
                    <span class="mt-1.5 block text-sm font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                        {{ $layer['title'] }}
                    </span>
                    <span class="mt-0.5 block font-mono text-[10px] text-ink-500 dark:text-ink-400">
                        {{ $layer['stack'] }}
                    </span>
                </button>
            @endforeach
        </div>
    </div>

    {{-- Live Stratum Readout --}}
    <div class="rounded-lg border border-ink-200 bg-ink-50/80 p-3.5 dark:border-ink-800 dark:bg-ink-950/70">
        <div class="flex items-center justify-between gap-2">
            <p class="text-xs font-semibold text-ink-900 dark:text-ink-50" x-text="layers[active].title">Meridian API</p>
            <div class="flex items-center gap-1" role="tablist" aria-label="{{ __('Inspect architecture layer') }}">
                @foreach ($layers as $layer)
                    <button
                        type="button"
                        role="tab"
                        @click="active = {{ $layer['index'] }}"
                        :aria-selected="active === {{ $layer['index'] }}"
                        :class="active === {{ $layer['index'] }} ? 'bg-signal-600 text-white dark:bg-signal-500 dark:text-ink-950' : 'text-ink-500 hover:text-ink-900 dark:text-ink-400 dark:hover:text-ink-100'"
                        class="focus-ring rounded px-2 py-0.5 font-mono text-[10px] font-medium transition-colors"
                    >
                        L{{ 3 - $layer['index'] }}
                    </button>
                @endforeach
            </div>
        </div>
        <p class="mt-1.5 text-xs leading-relaxed text-ink-600 dark:text-ink-400" x-text="layers[active].detail">
            {{ $layers[0]['detail'] }}
        </p>
    </div>
</div>
