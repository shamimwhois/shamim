@props([
    'eyebrow' => null,
    'title',
    'description' => null,
    'icon' => 'document-text',
    'level' => 2,
])

<section class="sui-hero relative overflow-hidden p-6 sm:p-8">
    <div class="relative flex flex-wrap items-start justify-between gap-6">
        <div class="min-w-0">
            @if ($eyebrow)
                <p class="font-mono text-2xs font-medium uppercase tracking-widest text-ink-300 dark:text-sui-muted">
                    {{ $eyebrow }}
                </p>
            @endif

            <{{ 'h'.$level }} class="mt-2 text-2xl font-semibold tracking-tightest text-white sm:text-3xl dark:text-sui-ink">
                {{ $title }}
            </{{ 'h'.$level }}>

            @if ($description)
                <p class="mt-2 max-w-xl text-sm leading-relaxed text-ink-300 dark:text-sui-body">
                    {{ $description }}
                </p>
            @endif

            @if ($actions ?? null)
                <div class="mt-5 flex flex-wrap items-center gap-2">
                    {{ $actions }}
                </div>
            @endif
        </div>

        <div
            aria-hidden="true"
            class="grid size-12 shrink-0 place-items-center rounded-lg border border-white/15 bg-white/5 text-signal-400 dark:border-sui-border dark:bg-sui-well dark:text-sui-accent"
        >
            <flux:icon :name="$icon" class="size-6" />
        </div>
    </div>
</section>
