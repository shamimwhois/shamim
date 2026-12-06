@php
    /**
     * The public site footer.
     */
    $profile = \App\Data\AuthorProfile::fromConfig();
    $siteSettings = app(\App\Services\SiteSettings::class);
    $cv = $siteSettings->cvAction();
    $availabilityStatus = $siteSettings->availabilityStatus();

    $columns = [
        'Explore' => [
            ['label' => 'Writing', 'route' => 'blog.index'],
            ['label' => 'Social', 'route' => 'social.index'],
            ['label' => 'Marketplace', 'route' => 'marketplace.index'],
            ['label' => 'RSS feed', 'route' => 'feed', 'raw' => true],
            ['label' => 'Sitemap', 'route' => 'sitemap', 'raw' => true],
        ],
        'Elsewhere' => collect(['github', 'linkedin', 'x'])
            ->map(fn (string $key) => $profile->link($key))
            ->filter()
            ->map(fn (array $link) => [
                'label' => $link['label'],
                'url' => $link['url'],
                'external' => true,
            ])
            ->all(),
        'Portfolio' => array_values(array_filter([
            ['label' => 'About', 'route' => 'about'],
            ['label' => 'Resume', 'route' => 'resume'],
            $cv['visible'] && $cv['mode'] !== 'resume'
                ? [
                    'label' => $cv['label'],
                    'url' => $cv['url'],
                    'external' => $cv['external'],
                ]
                : null,
            ['label' => 'Get in touch', 'url' => route('about').'#about-contact', 'external' => false],
        ])),
    ];
@endphp

<footer class="mt-24 border-t border-ink-200 dark:border-ink-800">
    <div class="shell py-14">
        <div class="grid gap-10 md:grid-cols-[1.4fr_repeat(3,1fr)]">
            {{-- Identity + status line --}}
            <div>
                <p class="font-mono text-sm font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                    {{ $profile->name }}
                </p>
                <p class="mt-2 max-w-xs text-sm leading-relaxed text-ink-600 dark:text-ink-400">
                    {{ $profile->role }}
                    @if ($profile->location !== '')
                        · {{ $profile->location }}
                    @endif
                </p>

                @if ($profile->availability !== '')
                    <p class="mt-5 inline-flex items-center gap-2 rounded-xs border border-ink-200 px-2.5 py-1 font-mono text-2xs font-medium text-ink-700 dark:border-ink-800 dark:text-ink-300">
                        <span class="size-1.5 rounded-full {{ $availabilityStatus->dotClass() }}" aria-hidden="true"></span>
                        {{ $profile->availability }}
                    </p>
                @endif
            </div>

            {{-- Link columns --}}
            @foreach ($columns as $heading => $links)
                <nav aria-label="{{ $heading }}">
                    <h2 class="font-mono text-2xs font-medium uppercase tracking-widest text-ink-500 dark:text-ink-400">
                        {{ $heading }}
                    </h2>
                    <ul class="mt-4 space-y-2.5">
                        @foreach ($links as $link)
                            <li>
                                @if (! empty($link['external']))
                                    <a
                                        href="{{ $link['url'] }}"
                                        target="_blank"
                                        rel="noopener noreferrer me"
                                        class="focus-ring rounded-xs text-sm text-ink-700 transition-colors hover:text-signal-700 dark:text-ink-300 dark:hover:text-signal-400"
                                    >
                                        {{ $link['label'] }}<span class="sr-only"> (opens in a new tab)</span>
                                    </a>
                                @else
                                    <a
                                        href="{{ isset($link['route']) ? route($link['route']) : $link['url'] }}"
                                        @if (isset($link['route']) && empty($link['raw'])) wire:navigate @endif
                                        class="focus-ring rounded-xs text-sm text-ink-700 transition-colors hover:text-signal-700 dark:text-ink-300 dark:hover:text-signal-400"
                                    >
                                        {{ $link['label'] }}
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endforeach
        </div>

        <div class="hairline my-10"></div>

        {{-- Build stamp --}}
        <div class="flex flex-col gap-3 text-2xs text-ink-600 sm:flex-row sm:items-center sm:justify-between dark:text-ink-400">
            <p class="font-mono">
                &copy; {{ now()->year }} {{ $profile->name }} · All rights reserved.
            </p>
            <p class="font-mono">
                Built with <span class="text-ink-800 dark:text-ink-300">Laravel</span>
                · <span class="text-ink-800 dark:text-ink-300">Livewire</span>
                · <span class="text-ink-800 dark:text-ink-300">Tailwind CSS</span>
            </p>
        </div>
    </div>
</footer>
