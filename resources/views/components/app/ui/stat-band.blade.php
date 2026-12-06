@props([
    /** @var array<int, array{label: string, value: string}> $stats */
    'stats',
])

<div {{ $attributes->merge(['class' => 'border-b border-ink-200 dark:border-ink-800']) }}>
    <div class="shell">
        <dl class="grid grid-cols-2 divide-y divide-ink-200 md:grid-cols-4 md:divide-x md:divide-y-0 dark:divide-ink-800">
            @foreach ($stats as $index => $stat)
                @php
                    preg_match('/^(\d+)(.*)$/s', trim((string) $stat['value']), $parts);
                    $numeric = isset($parts[1]);
                    $pad = $numeric && strlen($parts[1]) < 2;
                    $display = $numeric
                        ? (($pad ? str_pad($parts[1], 2, '0', STR_PAD_LEFT) : $parts[1]).$parts[2])
                        : $stat['value'];
                @endphp

                <div
                    @class([
                        'px-4 py-7 text-center md:px-6 md:py-9',
                        'border-l border-ink-200 md:border-l-0 dark:border-ink-800' => $index % 2 === 1,
                    ])
                >
                    <dd class="font-mono text-3xl font-semibold tracking-tight text-signal-700 tabular-nums md:text-4xl dark:text-signal-400">
                        {{ $display }}
                    </dd>
                    <dt class="mt-2 font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">
                        {{ $stat['label'] }}
                    </dt>
                </div>
            @endforeach
        </dl>
    </div>
</div>
