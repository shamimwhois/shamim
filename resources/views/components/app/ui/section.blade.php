@props([
    'title' => null,
    'description' => null,
    'icon' => null,
    'tone' => 'default',
    'padded' => true,
    'headingId' => null,
])

@php
    $toneClasses = match ($tone) {
        'attention' => 'border-sui-attention-border bg-sui-attention-wash/60 dark:border-sui-attention-border/30 dark:bg-sui-attention-wash/25',
        default => 'sui-card',
    };

    $hasHeader = $title !== null || isset($actions) || isset($icon);
@endphp

<section {{ $attributes->merge(['class' => 'overflow-hidden rounded-xl border '.$toneClasses]) }}>
    @if ($hasHeader)
        <header @class([
            'flex flex-wrap items-start justify-between gap-4 border-b px-5 py-4',
            'border-sui-attention-border/50 dark:border-sui-attention-border/25' => $tone === 'attention',
            'border-sui-hairline' => $tone !== 'attention',
        ])>
            <div class="flex min-w-0 items-start gap-3">
                @if ($icon)
                    <span @class([
                        'grid size-8 shrink-0 place-items-center rounded-md border',
                        'border-sui-attention-border bg-sui-attention-wash/60 text-sui-attention dark:border-sui-attention-border/40 dark:bg-sui-attention-wash/40 dark:text-sui-attention' => $tone === 'attention',
                        'border-sui-hairline bg-sui-well text-sui-muted' => $tone !== 'attention',
                    ])>
                        <flux:icon :name="$icon" class="size-4" />
                    </span>
                @endif

                <div class="min-w-0">
                    @if ($title)
                        <h2
                            @if ($headingId) id="{{ $headingId }}" @endif
                            class="text-sm font-semibold tracking-tight text-sui-ink"
                        >
                            {{ $title }}
                        </h2>
                    @endif

                    @if ($description)
                        <p class="mt-0.5 text-xs leading-normal text-sui-muted">
                            {{ $description }}
                        </p>
                    @endif
                </div>
            </div>

            @isset($actions)
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    {{ $actions }}
                </div>
            @endisset
        </header>
    @endif

    <div @class(['p-5' => $padded, 'p-0' => ! $padded])>
        {{ $slot }}
    </div>
</section>
