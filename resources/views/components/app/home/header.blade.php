@php
    /**
     * The public site header.
     *
     * A single sticky bar. On desktop the nav is inline; below `md` it collapses
     * into a disclosure panel. The wordmark reads live from Admin SiteSettings.
     */
    $siteSettings = app(\App\Services\SiteSettings::class);
    $brandMark = $siteSettings->brandMark();

    $nav = [
        ['label' => 'Writing', 'route' => 'blog.index', 'pattern' => 'blog.*'],
        ['label' => 'Social', 'route' => 'social.index', 'pattern' => 'social.*'],
        ['label' => 'Marketplace', 'route' => 'marketplace.index', 'pattern' => 'marketplace.*'],
        ['label' => 'About', 'route' => 'about', 'pattern' => 'about'],
        ['label' => 'Resume', 'route' => 'resume', 'pattern' => 'resume'],
    ];

    $cartCount = auth()->check()
        ? \App\Models\CartItem::cartCountFor((int) auth()->id())
        : 0;

    $workspaceLabel = match (auth()->user()?->accountRole()) {
        \App\Enums\AccountRole::Admin => __('Admin Console'),
        \App\Enums\AccountRole::Seller => __('Seller Studio'),
        default => __('Workspace'),
    };
@endphp

<header
    x-data="{ open: false }"
    @keydown.escape.window="open = false"
    class="sticky top-0 z-40 border-b border-ink-200 bg-white/95 dark:border-ink-800 dark:bg-ink-950/95"
>
    <div class="shell flex h-16 items-center justify-between gap-6">
        {{-- Wordmark --}}
        <a
            href="{{ route('home') }}"
            wire:navigate
            class="focus-ring group flex items-center gap-2.5 rounded-sm font-mono text-sm font-semibold tracking-tight text-ink-900 dark:text-ink-50"
        >
            <x-app.icon.logo-mark
                size="md"
                class="border border-ink-900/15 bg-ink-900 font-mono text-signal-400 transition-colors group-hover:border-signal-500/40 dark:border-ink-50/15 dark:bg-ink-50 dark:text-ink-950"
            />
            <span>{{ $brandMark }}</span>
        </a>

        {{-- Desktop navigation + utility controls --}}
        <div class="hidden items-center gap-3 md:flex">
            <nav class="flex items-center gap-1" aria-label="Primary">
                @foreach ($nav as $item)
                    @php $current = request()->routeIs($item['pattern']); @endphp
                    <a
                        href="{{ route($item['route']) }}"
                        wire:navigate
                        @if ($current) aria-current="page" @endif
                        @class([
                            'focus-ring relative rounded-sm px-3 py-2 text-sm font-medium transition-colors',
                            'text-ink-900 dark:text-ink-50' => $current,
                            'text-ink-600 hover:text-ink-900 dark:text-ink-400 dark:hover:text-ink-100' => ! $current,
                        ])
                    >
                        {{ $item['label'] }}
                        @if ($current)
                            <span aria-hidden="true" class="absolute inset-x-3 -bottom-px h-px bg-signal-600 dark:bg-signal-400"></span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <span aria-hidden="true" class="h-4 w-px bg-ink-200 dark:bg-ink-800"></span>

            <div class="flex items-center gap-1.5">
                <x-app.ui.theme-toggle />

                <flux:button
                    variant="ghost"
                    size="sm"
                    :href="route('blog.index', ['focus' => 'search'])"
                    wire:navigate
                    icon="magnifying-glass"
                    aria-label="Search writing"
                    title="Search writing"
                />

                @auth
                    <a
                        href="{{ route('cart.index') }}"
                        wire:navigate
                        aria-label="{{ __('Shopping cart') }}"
                        title="{{ __('Cart') }}"
                        class="focus-ring relative grid size-8 place-items-center rounded-md text-ink-600 transition-colors hover:bg-ink-100 hover:text-ink-900 dark:text-ink-300 dark:hover:bg-ink-900 dark:hover:text-ink-50"
                    >
                        <flux:icon name="shopping-bag" class="size-4" />
                        @if ($cartCount > 0)
                            <span class="absolute -right-0.5 -top-0.5 grid min-w-4 place-items-center rounded-full bg-signal-600 px-1 font-mono text-[10px] font-semibold tabular-nums text-white dark:bg-signal-500 dark:text-ink-950">
                                {{ $cartCount }}
                            </span>
                        @endif
                    </a>

                    <flux:button variant="filled" size="sm" :href="route(auth()->user()->dashboardRoute())" wire:navigate icon="squares-2x2">
                        {{ $workspaceLabel }}
                    </flux:button>
                @else
                    <a
                        href="{{ route('home') }}#contact"
                        class="focus-ring inline-flex h-8 items-center rounded-md border border-signal-600/40 bg-signal-50/70 px-3 text-xs font-semibold text-signal-800 transition-colors hover:border-signal-600 hover:bg-signal-100 dark:border-signal-500/40 dark:bg-signal-950/60 dark:text-signal-300 dark:hover:border-signal-400"
                    >
                        {{ __('Hire me') }}
                    </a>

                    <flux:button variant="primary" size="sm" :href="route('login')">
                        Sign in
                    </flux:button>
                @endauth
            </div>
        </div>

        {{-- Mobile trigger --}}
        <button
            type="button"
            class="focus-ring -mr-2 grid size-10 place-items-center rounded-sm text-ink-600 transition-colors hover:bg-ink-100 md:hidden dark:text-ink-300 dark:hover:bg-ink-900"
            @click="open = ! open"
            :aria-expanded="open"
            aria-controls="mobile-nav"
            aria-label="Toggle navigation"
        >
            <svg x-show="! open" class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            </svg>
            <svg x-show="open" x-cloak class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    {{-- Mobile nav panel --}}
    <div
        id="mobile-nav"
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 -translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-2"
        class="border-t border-ink-200 bg-white md:hidden dark:border-ink-800 dark:bg-ink-950"
    >
        <div class="shell py-4">
            <nav class="flex flex-col gap-1" aria-label="Primary mobile">
                @foreach ($nav as $item)
                    @php $current = request()->routeIs($item['pattern']); @endphp
                    <a
                        href="{{ route($item['route']) }}"
                        wire:navigate
                        @if ($current) aria-current="page" @endif
                        @class([
                            'focus-ring rounded-sm px-3 py-3 text-base font-medium transition-colors',
                            'bg-ink-50 text-ink-900 dark:bg-ink-900 dark:text-ink-50' => $current,
                            'text-ink-600 hover:bg-ink-50 dark:text-ink-300 dark:hover:bg-ink-900' => ! $current,
                        ])
                    >
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="hairline my-3"></div>

            <div class="flex flex-col gap-1">
                <div class="flex items-center justify-between px-3 py-2">
                    <span class="text-base font-medium text-ink-600 dark:text-ink-300">
                        {{ __('Theme') }}
                    </span>
                    <x-app.ui.theme-toggle />
                </div>

                @auth
                    <a
                        href="{{ route('cart.index') }}"
                        wire:navigate
                        class="focus-ring flex items-center justify-between rounded-sm px-3 py-3 text-base font-medium text-ink-600 transition-colors hover:bg-ink-50 dark:text-ink-300 dark:hover:bg-ink-900"
                    >
                        <span>{{ __('Cart') }}</span>
                        @if ($cartCount > 0)
                            <span class="font-mono text-xs text-signal-600 dark:text-signal-400">{{ $cartCount }}</span>
                        @endif
                    </a>

                    <a
                        href="{{ route(auth()->user()->dashboardRoute()) }}"
                        wire:navigate
                        class="focus-ring rounded-sm px-3 py-3 text-base font-medium text-ink-600 transition-colors hover:bg-ink-50 dark:text-ink-300 dark:hover:bg-ink-900"
                    >
                        {{ $workspaceLabel }}
                    </a>
                @else
                    <a
                        href="{{ route('login') }}"
                        class="focus-ring rounded-sm px-3 py-3 text-base font-medium text-ink-600 transition-colors hover:bg-ink-50 dark:text-ink-300 dark:hover:bg-ink-900"
                    >
                        {{ __('Sign in') }}
                    </a>
                @endauth
            </div>
        </div>
    </div>
</header>
