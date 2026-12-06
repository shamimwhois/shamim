<?php

use App\Data\AuthorProfile;
use App\Data\PostMetrics;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Services\SiteSettings;
use App\Support\Seo;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The landing page — structured for Senior / Staff Laravel hiring managers.
 *
 * Structure, top to bottom:
 *   01 Hero          — Senior Laravel positioning, hiring-first CTAs, 1-click email copy,
 *                      interactive 3D production topology blueprint, quick facts, and live platform proof
 *   02 Case studies  — outcome-first production systems with impact metrics & expandable architecture notes
 *   03 Capabilities  — domain-filterable Laravel, PostgreSQL, Security/Payments, and DevOps stack matrix
 *   04 Writing       — featured and latest deep-dive technical articles
 *   05 Contact       — recruiter SLA facts, 1-click email copy, and quick-fill hiring inquiry form
 */
new #[Title('Senior Laravel & Backend Engineer')] class extends Component
{
    public function mount(): void
    {
        $profile = $this->profile();
        $settings = $this->settings();

        $sameAs = array_values(array_filter([
            $profile->link('github')['url'] ?? null,
            $profile->link('linkedin')['url'] ?? null,
            $profile->link('x')['url'] ?? null,
        ]));

        app(Seo::class)
            ->set([
                'title' => $profile->name.' — '.$profile->role,
                'description' => $profile->tagline,
                'canonical' => route('home'),
                'type' => 'profile',
                'authorName' => $profile->name,
            ])
            ->addSchema([
                '@type' => 'WebSite',
                'name' => $settings->brandName(),
                'url' => route('home'),
                'description' => $profile->tagline,
            ])
            ->addSchema([
                '@type' => 'Person',
                'name' => $profile->name,
                'jobTitle' => $profile->role,
                'description' => $profile->bio,
                'url' => route('about'),
                'knowsAbout' => ['Laravel', 'PHP 8.4', 'PostgreSQL', 'Redis', 'Laravel Horizon', 'Livewire', 'Payment Gateways', 'Application Security'],
                'sameAs' => $sameAs,
            ]);
    }

    public function profile(): AuthorProfile
    {
        return AuthorProfile::fromConfig();
    }

    public function settings(): SiteSettings
    {
        return app(SiteSettings::class);
    }

    /**
     * @return Collection<int, Post>
     */
    #[Computed]
    public function posts(): Collection
    {
        return Post::query()
            ->cardColumns()
            ->published()
            ->recent()
            ->with(['category:id,name,slug', 'tags:id,name,slug'])
            ->withCount(['comments' => fn ($query) => $query->approved()])
            ->limit((int) config('portfolio.blog.latest_limit', 6))
            ->get();
    }

    /**
     * @return Collection<int, Post>
     */
    #[Computed]
    public function featured(): Collection
    {
        return $this->posts->where('is_featured', true)->take(1)->values();
    }

    /**
     * @return Collection<int, Post>
     */
    #[Computed]
    public function latest(): Collection
    {
        $leadIds = $this->featured->pluck('id');

        return $this->posts->reject(fn (Post $post) => $leadIds->contains($post->id))->values();
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()
            ->ordered()
            ->where('posts_count', '>', 0)
            ->get();
    }

    /**
     * @return Collection<int, Tag>
     */
    #[Computed]
    public function tags(): Collection
    {
        return Tag::query()
            ->popular()
            ->where('posts_count', '>', 0)
            ->limit(12)
            ->get();
    }

    #[Computed]
    public function metrics(): PostMetrics
    {
        return PostMetrics::forSite();
    }
}; ?>

@php
    $profile = $this->profile();
    $settings = $this->settings();
    $cv = $settings->cvAction();
    $availabilityStatus = $settings->availabilityStatus();
    $emailLink = $profile->link('email');
    $emailAddress = $emailLink ? str_replace('mailto:', '', (string) $emailLink['url']) : '';
@endphp

<div>
    {{-- 01 — Hero & 3D Production Topology --}}
    <section class="relative overflow-hidden" aria-labelledby="hero-heading">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 grid-field"></div>

        <div class="shell relative pb-18 pt-16 sm:pt-22 lg:pb-22 lg:pt-24">
            <div class="grid items-center gap-12 lg:grid-cols-[minmax(0,1.22fr)_minmax(0,1fr)] lg:gap-14">
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <x-app.ui.section-marker :number="1" :label="$profile->availability ?: $availabilityStatus->label()" accent />
                        <span class="inline-flex items-center gap-1.5 rounded-xs border border-ink-200 bg-white/80 px-2 py-0.5 font-mono text-2xs text-ink-600 dark:border-ink-800 dark:bg-ink-900/70 dark:text-ink-300">
                            <span class="size-1.5 rounded-full {{ $availabilityStatus->dotClass() }}" aria-hidden="true"></span>
                            {{ $settings->workPreference() }}
                        </span>
                        <span class="hidden rounded-xs border border-ink-200 bg-white/80 px-2 py-0.5 font-mono text-2xs text-ink-500 sm:inline-flex dark:border-ink-800 dark:bg-ink-900/70 dark:text-ink-400">
                            {{ $settings->timezone() }}
                        </span>
                    </div>

                    <h1
                        id="hero-heading"
                        class="mt-7 max-w-3xl text-4xl font-semibold leading-[1.06] tracking-tightest text-ink-900 sm:text-5xl dark:text-ink-50"
                    >
                        {{ $profile->name }}
                        <span class="mt-3 block text-2xl font-normal leading-snug tracking-tight text-ink-600 sm:text-3xl dark:text-ink-400">
                            {{ $profile->role }}
                        </span>
                    </h1>

                    <p class="mt-6 max-w-xl text-base leading-relaxed text-ink-700 sm:text-lg dark:text-ink-300">
                        {{ $profile->tagline }}
                    </p>

                    {{-- Recruiter & Hiring Manager Fast-Track CTAs --}}
                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <a
                            href="#contact"
                            class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md bg-signal-600 px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                        >
                            <flux:icon name="envelope" class="size-4" />
                            {{ __('Hire / Interview me') }}
                        </a>

                        @if ($cv['visible'])
                            <a
                                href="{{ $cv['url'] }}"
                                @if ($cv['external']) target="_blank" rel="noopener noreferrer" @elseif ($cv['mode'] === 'resume') wire:navigate @endif
                                class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md border border-ink-300 bg-white px-4 py-2.5 text-sm font-medium text-ink-800 transition-colors hover:border-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100 dark:hover:border-ink-400"
                            >
                                <flux:icon name="{{ $cv['mode'] === 'uploaded' ? 'arrow-down-tray' : 'document-text' }}" class="size-4 text-signal-600 dark:text-signal-400" />
                                {{ $cv['label'] }}
                            </a>
                        @endif

                        <a
                            href="#work"
                            class="focus-ring inline-flex min-h-11 items-center gap-1.5 rounded-md border border-transparent px-3 py-2 text-sm font-medium text-ink-700 transition-colors hover:text-signal-700 dark:text-ink-300 dark:hover:text-signal-400"
                        >
                            {{ __('Case studies') }}
                            <span aria-hidden="true">&darr;</span>
                        </a>
                    </div>

                    {{-- Direct Contact & Social Verification Strip --}}
                    <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 font-mono text-xs text-ink-500 dark:text-ink-400">
                        @if ($emailAddress !== '')
                            <button
                                type="button"
                                x-data="{ copied: false }"
                                @click="(navigator.clipboard?.writeText(@js($emailAddress)) ?? Promise.resolve()).catch(() => {}); copied = true; setTimeout(() => copied = false, 2000)"
                                class="focus-ring inline-flex items-center gap-1.5 rounded-xs text-ink-600 transition-colors hover:text-signal-700 dark:text-ink-300 dark:hover:text-signal-400"
                            >
                                <flux:icon name="clipboard-document" class="size-3.5" />
                                <span x-show="!copied">{{ $emailAddress }}</span>
                                <span x-show="copied" x-cloak class="text-signal-600 dark:text-signal-400">{{ __('Email copied') }}</span>
                            </button>
                        @endif

                        @if ($github = $profile->link('github'))
                            <a href="{{ $github['url'] }}" target="_blank" rel="noopener noreferrer" class="focus-ring inline-flex items-center gap-1.5 hover:text-signal-700 dark:hover:text-signal-400">
                                <x-app.ui.social-icon network="github" class="size-3.5" />
                                <span>GitHub</span>
                            </a>
                        @endif

                        @if ($linkedin = $profile->link('linkedin'))
                            <a href="{{ $linkedin['url'] }}" target="_blank" rel="noopener noreferrer" class="focus-ring inline-flex items-center gap-1.5 hover:text-signal-700 dark:hover:text-signal-400">
                                <x-app.ui.social-icon network="linkedin" class="size-3.5" />
                                <span>LinkedIn</span>
                            </a>
                        @endif
                    </div>
                </div>

                {{-- Interactive pure-CSS 3D isometric production architecture blueprint --}}
                <div class="w-full">
                    <x-app.ui.systems-blueprint-3d />
                </div>
            </div>

            {{-- Quick facts rail --}}
            <dl class="mt-14 grid grid-cols-2 gap-x-8 gap-y-6 border-t border-ink-200 pt-8 sm:grid-cols-4 dark:border-ink-800">
                @foreach ($profile->stats as $stat)
                    <div>
                        <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">
                            {{ $stat['label'] }}
                        </dt>
                        <dd class="mt-2 text-2xl font-semibold tabular-nums tracking-tight text-ink-900 dark:text-ink-50">
                            {{ $stat['value'] }}
                        </dd>
                    </div>
                @endforeach
            </dl>

            {{-- Verifiable Live Codebase Proof Bar --}}
            @if ($profile->engineeringStandards !== [])
                <div class="mt-10 rounded-xl border border-ink-200 bg-ink-50/70 p-4 sm:p-5 dark:border-ink-800 dark:bg-ink-900/40">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-200 pb-3 dark:border-ink-800">
                        <p class="font-mono text-2xs font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                            {{ __('Live proof · Engineered into this platform') }}
                        </p>
                        <a href="{{ route('resume') }}" wire:navigate class="font-mono text-2xs text-ink-600 hover:text-signal-700 dark:text-ink-400 dark:hover:text-signal-400">
                            {{ __('Inspect full ATS resume →') }}
                        </a>
                    </div>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($profile->engineeringStandards as $std)
                            <div>
                                <p class="font-mono text-2xs uppercase tracking-wider text-ink-500 dark:text-ink-400">{{ $std['label'] }}</p>
                                <p class="mt-1 text-sm font-semibold text-ink-900 dark:text-ink-50">{{ $std['value'] }}</p>
                                <p class="mt-1 text-xs leading-relaxed text-ink-600 dark:text-ink-400">{{ $std['detail'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>

    {{-- 02 — Production Case Studies (Moved immediately after Hero for hiring managers) --}}
    <section id="work" data-reveal class="scroll-mt-24 border-t border-ink-200 py-20 lg:py-24 dark:border-ink-800" aria-labelledby="work-heading">
        <div class="shell">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <div>
                    <x-app.ui.section-marker :number="2" label="Case studies" />
                    <h2 id="work-heading" class="mt-5 max-w-2xl text-3xl font-semibold tracking-tightest text-ink-900 dark:text-ink-50">
                        {{ __('Production systems built & scaled') }}
                    </h2>
                    <p class="mt-3 max-w-2xl text-base leading-relaxed text-ink-600 dark:text-ink-400">
                        {{ __('Measurable outcomes first, Laravel & database architecture behind each number second.') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <a
                        href="{{ route('about') }}#about-experience"
                        wire:navigate
                        class="group inline-flex items-center gap-1.5 font-mono text-xs font-medium text-ink-600 transition-colors hover:text-signal-700 dark:text-ink-300 dark:hover:text-signal-400"
                    >
                        {{ __('Career timeline') }}
                        <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                    </a>
                    <a
                        href="{{ route('marketplace.index') }}"
                        wire:navigate
                        class="group inline-flex items-center gap-1.5 font-mono text-xs font-medium text-signal-700 transition-colors hover:text-signal-600 dark:text-signal-400 dark:hover:text-signal-300"
                    >
                        {{ __('Explore Laravel packages') }}
                        <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">&rarr;</span>
                    </a>
                </div>
            </div>

            <div class="mt-12 space-y-5">
                @foreach ($profile->projects as $index => $project)
                    <article
                        x-data="{ open: false }"
                        data-depth-card
                        class="group relative rounded-xl border border-ink-200 bg-white p-6 transition-colors hover:border-ink-300 sm:p-8 dark:border-ink-800 dark:bg-ink-950 dark:hover:border-ink-700"
                    >
                        <div class="grid gap-6 lg:grid-cols-[260px_1fr]">
                            <div class="flex flex-col justify-between gap-4">
                                <div>
                                    <p class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">
                                        {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }} &middot; {{ $project['role'] }}
                                    </p>
                                    <h3 class="mt-2.5 text-xl font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                                        {{ $project['name'] }}
                                    </h3>
                                    @if (! empty($project['scale']))
                                        <p class="mt-1 font-mono text-2xs text-ink-500 dark:text-ink-400">
                                            {{ $project['scale'] }}
                                        </p>
                                    @endif
                                </div>

                                @if (! empty($project['metric']))
                                    <div class="inline-flex w-fit items-center gap-2 rounded-md border border-signal-300/70 bg-signal-50/70 px-3 py-1.5 font-mono text-xs font-semibold text-signal-800 dark:border-signal-800/70 dark:bg-signal-950/50 dark:text-signal-300">
                                        <span class="size-1.5 rounded-full bg-signal-500" aria-hidden="true"></span>
                                        {{ $project['metric'] }}
                                    </div>
                                @endif
                            </div>

                            <div>
                                <p class="text-sm font-medium text-ink-600 dark:text-ink-400">
                                    {{ $project['summary'] }}
                                </p>

                                <p class="mt-3.5 border-l-2 border-signal-600 pl-4 text-base leading-relaxed text-ink-800 dark:border-signal-500 dark:text-ink-200">
                                    {{ $project['outcome'] }}
                                </p>

                                @if (! empty($project['architecture_notes']))
                                    <div class="mt-4">
                                        <button
                                            type="button"
                                            @click="open = !open"
                                            :aria-expanded="open"
                                            class="focus-ring inline-flex items-center gap-1.5 rounded-xs font-mono text-2xs font-medium uppercase tracking-wider text-signal-700 hover:underline dark:text-signal-400"
                                        >
                                            <span x-text="open ? 'Hide architecture & trade-offs' : 'Inspect architecture & trade-offs'">Inspect architecture &amp; trade-offs</span>
                                            <span aria-hidden="true" x-text="open ? '−' : '+'">+</span>
                                        </button>

                                        <div
                                            x-show="open"
                                            x-cloak
                                            class="mt-3 rounded-lg border border-ink-200 bg-ink-50/80 p-4 text-xs leading-relaxed text-ink-700 dark:border-ink-800 dark:bg-ink-900/60 dark:text-ink-300"
                                        >
                                            <p class="font-mono text-[10px] font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                                                {{ __('Implementation & Trade-offs') }}
                                            </p>
                                            <p class="mt-1.5">{{ $project['architecture_notes'] }}</p>
                                        </div>
                                    </div>
                                @endif

                                <ul class="mt-5 flex flex-wrap gap-1.5">
                                    @foreach ($project['stack'] as $tech)
                                        <li class="rounded-xs border border-ink-200 bg-ink-50 px-2 py-0.5 font-mono text-2xs font-medium text-ink-700 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-300">
                                            {{ $tech }}
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 03 — Senior Laravel Capabilities & Domain Matrix --}}
    <section
        id="expertise"
        x-data="{ domain: 'all' }"
        data-reveal
        class="scroll-mt-24 border-y border-ink-200 bg-ink-50/60 py-20 lg:py-24 dark:border-ink-800 dark:bg-ink-900/30"
        aria-labelledby="expertise-heading"
    >
        <div class="shell">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <div>
                    <x-app.ui.section-marker :number="3" label="Senior Laravel Stack" />
                    <h2 id="expertise-heading" class="mt-5 max-w-2xl text-3xl font-semibold tracking-tightest text-ink-900 dark:text-ink-50">
                        {{ __('Production engineering capabilities') }}
                    </h2>
                </div>

                <div class="flex flex-wrap gap-1.5" role="tablist" aria-label="{{ __('Filter technical stack by domain') }}">
                    @foreach ([
                        'all' => 'All domains',
                        'laravel' => 'Laravel & Livewire',
                        'data' => 'Data & Queues',
                        'security' => 'Security & Payments',
                        'devops' => 'Testing & DevOps',
                    ] as $key => $label)
                        <button
                            type="button"
                            role="tab"
                            @click="domain = '{{ $key }}'"
                            :aria-selected="domain === '{{ $key }}'"
                            :class="domain === '{{ $key }}' ? 'border-signal-600 bg-signal-600 text-white dark:border-signal-500 dark:bg-signal-500 dark:text-ink-950' : 'border-ink-200 bg-white text-ink-600 hover:border-ink-400 dark:border-ink-800 dark:bg-ink-950 dark:text-ink-300'"
                            class="focus-ring rounded-md border px-3 py-1.5 font-mono text-2xs font-medium transition-colors"
                        >
                            {{ __($label) }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($profile->expertise as $item)
                    @php($itemDomain = $item['domain'] ?? 'laravel')
                    <div
                        x-show="domain === 'all' || domain === '{{ $itemDomain }}'"
                        class="group flex flex-col rounded-xl border border-ink-200 bg-white p-6 transition-colors hover:border-signal-500/60 dark:border-ink-800 dark:bg-ink-950 dark:hover:border-signal-500/50"
                    >
                        <div class="flex size-9 items-center justify-center rounded-md border border-ink-200 bg-ink-50 text-ink-600 transition-colors group-hover:border-signal-500 group-hover:text-signal-700 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-300 dark:group-hover:border-signal-500 dark:group-hover:text-signal-400">
                            <flux:icon :name="$item['icon']" class="size-4.5" />
                        </div>

                        <h3 class="mt-5 text-base font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                            {{ $item['title'] }}
                        </h3>

                        <p class="mt-2.5 text-sm leading-relaxed text-ink-600 dark:text-ink-400">
                            {{ $item['description'] }}
                        </p>

                        <ul class="mt-auto flex flex-wrap gap-1.5 pt-5">
                            @foreach ($item['tags'] as $tag)
                                <li class="rounded-xs border border-ink-200 bg-ink-50/70 px-2 py-0.5 font-mono text-2xs text-ink-600 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-300">
                                    {{ $tag }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 04 — Technical Writing --}}
    <section id="writing" data-reveal class="shell scroll-mt-24 py-20 lg:py-24" aria-labelledby="writing-heading">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div>
                <x-app.ui.section-marker :number="4" label="Technical writing" />
                <h2 id="writing-heading" class="mt-5 max-w-xl text-3xl font-semibold tracking-tightest text-ink-900 dark:text-ink-50">
                    {{ __('Notes on building systems that last') }}
                </h2>
            </div>

            <a
                href="{{ route('blog.index') }}"
                wire:navigate
                class="group inline-flex items-center gap-2 font-mono text-xs font-medium text-ink-600 transition-colors hover:text-signal-700 dark:text-ink-300 dark:hover:text-signal-400"
            >
                All {{ $this->metrics->publishedPosts }} posts
                <span aria-hidden="true" class="transition-transform group-hover:translate-x-0.5">→</span>
            </a>
        </div>

        @if ($this->posts->isEmpty())
            <x-app.ui.empty-state
                class="mt-10"
                title="No writing published yet"
                description="Posts will appear here once the first one goes out."
                icon="document-text"
            />
        @else
            @foreach ($this->featured as $post)
                <div class="mt-10">
                    <x-app.ui.post.card :post="$post" featured :heading-level="'h3'" />
                </div>
            @endforeach

            @if ($this->latest->isNotEmpty())
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($this->latest as $post)
                        <x-app.ui.post.card :post="$post" :heading-level="'h3'" />
                    @endforeach
                </div>
            @endif
        @endif

        @if ($this->categories->isNotEmpty() || $this->tags->isNotEmpty())
            <div class="mt-16 border-t border-ink-200 pt-10 dark:border-ink-800">
                <div class="grid gap-10 lg:grid-cols-[200px_1fr]">
                    <div>
                        <h3 class="font-mono text-2xs font-medium uppercase tracking-widest text-ink-500 dark:text-ink-400">
                            Categories
                        </h3>
                        <ul class="mt-4 space-y-2.5">
                            @foreach ($this->categories as $category)
                                <li>
                                    <a
                                        href="{{ route('blog.index', ['category' => $category->slug]) }}"
                                        wire:navigate
                                        class="group flex items-center justify-between gap-4 text-sm text-ink-700 transition-colors hover:text-signal-700 dark:text-ink-300 dark:hover:text-signal-400"
                                    >
                                        <span>{{ $category->name }}</span>
                                        <span class="font-mono text-2xs tabular-nums text-ink-500 dark:text-ink-400">
                                            {{ $category->posts_count }}
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div>
                        <h3 class="font-mono text-2xs font-medium uppercase tracking-widest text-ink-500 dark:text-ink-400">
                            Tags
                        </h3>
                        <ul class="mt-4 flex flex-wrap gap-1.5">
                            @foreach ($this->tags as $tag)
                                <li>
                                    <x-app.ui.tag-pill :tag="$tag" :count="$tag->posts_count" />
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif
    </section>

    {{-- 05 — Hire / Schedule Interview --}}
    <section id="contact" data-reveal class="scroll-mt-24 border-t border-ink-200 py-20 lg:py-24 dark:border-ink-800" aria-labelledby="contact-heading">
        <div class="shell">
            <div class="grid gap-12 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:items-start">
                <div>
                    <x-app.ui.section-marker :number="5" label="Hiring & Contact" />
                    <h2 id="contact-heading" class="mt-5 text-3xl font-semibold tracking-tightest text-ink-900 dark:text-ink-50">
                        {{ __('Ready to join your Laravel team') }}
                    </h2>
                    <p class="mt-4 max-w-md text-base leading-relaxed text-ink-600 dark:text-ink-400">
                        {{ __('Hiring a Senior or Staff Laravel engineer to scale your backend, clean up database bottlenecks, or lead payment & API architecture? Share the role scope or schedule an intro call.') }}
                    </p>

                    <dl class="mt-8 space-y-3 rounded-lg border border-ink-200 bg-ink-50/60 p-5 text-sm dark:border-ink-800 dark:bg-ink-900/40">
                        <div class="flex items-center justify-between gap-4">
                            <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">Availability</dt>
                            <dd class="inline-flex items-center gap-2 font-medium text-ink-900 dark:text-ink-50">
                                <span class="size-2 rounded-full {{ $availabilityStatus->dotClass() }}" aria-hidden="true"></span>
                                {{ $profile->availability }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-t border-ink-200 pt-3 dark:border-ink-800">
                            <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">Work mode</dt>
                            <dd class="text-ink-800 dark:text-ink-200">{{ $settings->workPreference() }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-t border-ink-200 pt-3 dark:border-ink-800">
                            <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">Timezone</dt>
                            <dd class="text-ink-800 dark:text-ink-200">{{ $settings->timezone() }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-t border-ink-200 pt-3 dark:border-ink-800">
                            <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">Response time</dt>
                            <dd class="text-ink-800 dark:text-ink-200">{{ $settings->responseSla() }}</dd>
                        </div>
                    </dl>

                    <div class="mt-6 flex flex-wrap gap-2.5">
                        @if ($emailAddress !== '')
                            <flux:button variant="ghost" :href="$emailLink['url']" icon="envelope">
                                {{ $emailAddress }}
                            </flux:button>
                        @endif

                        @if ($cv['visible'])
                            <flux:button
                                variant="ghost"
                                :href="$cv['url']"
                                :target="$cv['external'] ? '_blank' : null"
                                :rel="$cv['external'] ? 'noopener noreferrer' : null"
                                icon="document-text"
                            >
                                {{ $cv['label'] }}
                            </flux:button>
                        @endif

                        @if ($linkedin = $profile->link('linkedin'))
                            <flux:button
                                variant="ghost"
                                :href="$linkedin['url']"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                LinkedIn
                            </flux:button>
                        @endif
                    </div>
                </div>

                <div>
                    <livewire:contact-form />
                </div>
            </div>
        </div>
    </section>
</div>
