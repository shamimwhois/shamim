<?php

use App\Data\AuthorProfile;
use App\Models\Post;
use App\Services\SiteSettings;
use App\Support\Seo;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Resume')] class extends Component
{
    public function mount(): void
    {
        $profile = $this->profile();

        app(Seo::class)->set([
            'title' => 'Resume — '.$profile->name,
            'description' => $profile->role.' · '.$profile->yearsOfExperience.' years engineering distributed Laravel & PostgreSQL systems.',
            'canonical' => route('resume'),
            'type' => 'profile',
            'authorName' => $profile->name,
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
    public function selectedWriting(): Collection
    {
        return Post::query()
            ->cardColumns()
            ->published()
            ->orderByDesc('is_featured')
            ->recent()
            ->limit(4)
            ->get();
    }
}; ?>

<div class="shell py-12 lg:py-16">
    @php
        $profile = $this->profile();
        $settings = $this->settings();
        $cvAction = $settings->cvAction();
        $emailLink = $profile->link('email');
        $emailAddress = $emailLink ? str_replace('mailto:', '', (string) $emailLink['url']) : '';
        $recruiterBrief = implode("\n", [
            "{$profile->name} — {$profile->role} ({$profile->yearsOfExperience} yrs exp)",
            "Core Stack: Laravel 13, PHP 8.4, PostgreSQL, MySQL, Redis, Horizon, Livewire 4, Pest, PHPStan Lv 7, Payment Gateways & OWASP Security",
            "Highlights: 40M req/mo API (p95 840ms -> 190ms) | Double-entry settlement core (6h -> 11m recon) | 30+ systems shipped | 12 engineers mentored",
            "Availability: {$profile->availability} ({$settings->workPreference()} · {$settings->timezone()})",
            "Contact: {$emailAddress} | Resume: ".route('resume'),
        ]);
    @endphp

    {{-- Print-hidden Action Bar --}}
    <div class="mb-8 flex flex-wrap items-center justify-between gap-4 print:hidden">
        <div>
            <p class="font-mono text-2xs uppercase tracking-widest text-signal-700 dark:text-signal-400">
                {{ __('Curriculum Vitae · ATS & Print Ready') }}
            </p>
            <p class="mt-1 text-sm text-ink-600 dark:text-ink-400">
                {{ $settings->availabilityStatus()->badgeLabel() }} &middot; {{ $settings->workPreference() }} &middot; {{ $settings->timezone() }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @if ($settings->hasUploadedCv() && $settings->cvMode() === 'uploaded')
                <a
                    href="{{ route('cv.download') }}"
                    class="focus-ring inline-flex min-h-10 items-center gap-2 rounded-md bg-signal-600 px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                >
                    <flux:icon name="arrow-down-tray" class="size-4" />
                    {{ __('Download PDF CV') }}
                </a>
            @elseif ($cvAction['mode'] === 'external' && $cvAction['visible'])
                <a
                    href="{{ route('cv.download') }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="focus-ring inline-flex min-h-10 items-center gap-2 rounded-md bg-signal-600 px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                >
                    {{ __('Open external CV ↗') }}
                </a>
            @endif

            <button
                type="button"
                x-data="{ copied: false }"
                @click="(navigator.clipboard?.writeText(@js($recruiterBrief)) ?? Promise.resolve()).catch(() => {}); copied = true; setTimeout(() => copied = false, 2000)"
                class="focus-ring inline-flex min-h-10 items-center gap-2 rounded-md border border-ink-300 bg-white px-4 py-2 text-xs font-medium text-ink-800 transition-colors hover:border-signal-600 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100"
            >
                <flux:icon name="clipboard-document" class="size-4 text-signal-600 dark:text-signal-400" />
                <span x-show="!copied">{{ __('Copy Recruiter Summary') }}</span>
                <span x-show="copied" x-cloak class="text-signal-600 dark:text-signal-400">{{ __('Summary copied!') }}</span>
            </button>

            <button
                type="button"
                onclick="window.print()"
                class="focus-ring inline-flex min-h-10 items-center gap-2 rounded-md border border-ink-300 bg-white px-4 py-2 text-xs font-medium text-ink-800 transition-colors hover:border-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100"
            >
                <flux:icon name="printer" class="size-4" />
                {{ __('Print / Save as PDF') }}
            </button>

            <a
                href="{{ route('home') }}#contact"
                wire:navigate
                class="focus-ring inline-flex min-h-10 items-center rounded-md border border-ink-200 px-4 py-2 text-xs font-medium text-ink-700 hover:border-signal-600 hover:text-signal-700 dark:border-ink-800 dark:text-ink-300 dark:hover:text-signal-400"
            >
                {{ __('Schedule / Contact') }}
            </a>
        </div>
    </div>

    {{-- Layered Paper Sheet --}}
    <article class="sheet-3d mx-auto max-w-4xl rounded-xl border border-ink-200 bg-white p-8 sm:p-12 dark:border-ink-800 dark:bg-ink-900/90">
        {{-- Header --}}
        <header class="border-b border-ink-200 pb-6 dark:border-ink-800">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-semibold tracking-tightest text-ink-900 sm:text-4xl dark:text-ink-50">
                        {{ $profile->name }}
                    </h1>
                    <p class="mt-1.5 text-lg font-medium text-ink-700 dark:text-ink-300">
                        {{ $profile->role }}
                    </p>
                </div>

                <div class="space-y-1 text-left font-mono text-xs text-ink-600 sm:text-right dark:text-ink-400">
                    <p>{{ $profile->location }} ({{ $settings->timezone() }})</p>
                    @if ($emailAddress !== '')
                        <p><a href="mailto:{{ $emailAddress }}" class="hover:text-signal-700 dark:hover:text-signal-400">{{ $emailAddress }}</a></p>
                    @endif
                    <p>{{ $settings->workPreference() }} &middot; {{ $profile->yearsOfExperience }} yrs experience</p>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-x-5 gap-y-1 font-mono text-2xs text-ink-500 dark:text-ink-400">
                @foreach (['github', 'linkedin', 'x'] as $net)
                    @if ($link = $profile->link($net))
                        <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="hover:text-signal-700 dark:hover:text-signal-400">
                            {{ $link['label'] }}: {{ preg_replace('#^https?://#', '', (string) $link['url']) }}
                        </a>
                    @endif
                @endforeach
            </div>
        </header>

        {{-- Executive Summary --}}
        <section class="mt-7">
            <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                {{ __('Executive summary') }}
            </h2>
            <p class="mt-2.5 text-sm leading-relaxed text-ink-700 dark:text-ink-300">
                {{ $profile->bio }}
            </p>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($profile->stats as $stat)
                    <div class="rounded-md border border-ink-200 bg-ink-50/70 px-3 py-2.5 dark:border-ink-800 dark:bg-ink-950/60">
                        <p class="font-mono text-lg font-semibold tabular-nums text-ink-900 dark:text-ink-50">{{ $stat['value'] }}</p>
                        <p class="font-mono text-2xs text-ink-500 dark:text-ink-400">{{ $stat['label'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Core Competencies --}}
        <section class="mt-8 border-t border-ink-200 pt-7 dark:border-ink-800">
            <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                {{ __('Core technical competencies') }}
            </h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach ($profile->expertise as $domain)
                    <div class="text-xs leading-relaxed">
                        <span class="font-semibold text-ink-900 dark:text-ink-100">{{ $domain['title'] }}:</span>
                        <span class="text-ink-600 dark:text-ink-400">{{ implode(', ', $domain['tags']) }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Professional Experience --}}
        <section class="mt-8 border-t border-ink-200 pt-7 dark:border-ink-800">
            <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                {{ __('Professional experience') }}
            </h2>

            <div class="mt-4 space-y-7">
                @foreach ($profile->experience as $employer)
                    <div>
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="text-base font-semibold text-ink-900 dark:text-ink-50">{{ $employer['company'] }}</h3>
                            <span class="font-mono text-xs text-ink-500 dark:text-ink-400">{{ $employer['period'] }}</span>
                        </div>

                        <div class="mt-3 space-y-4">
                            @foreach ($employer['roles'] as $role)
                                <div>
                                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                                        <p class="text-sm font-medium text-ink-800 dark:text-ink-200">{{ $role['title'] }}</p>
                                        <span class="font-mono text-2xs text-ink-500 dark:text-ink-400">{{ $role['period'] }}</span>
                                    </div>
                                    <ul class="mt-2 list-disc space-y-1.5 pl-5 text-xs leading-relaxed text-ink-700 dark:text-ink-300">
                                        @foreach ($role['highlights'] as $highlight)
                                            <li>
                                                {{ $highlight['text'] }}
                                                <span class="font-mono text-2xs text-ink-500 dark:text-ink-400">({{ implode(', ', $highlight['stack']) }})</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Selected Production Systems --}}
        <section class="mt-8 border-t border-ink-200 pt-7 dark:border-ink-800">
            <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                {{ __('Selected systems shipped') }}
            </h2>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach ($profile->projects as $project)
                    <div class="rounded-md border border-ink-200 p-4 dark:border-ink-800">
                        <div class="flex items-baseline justify-between gap-2">
                            <h3 class="text-sm font-semibold text-ink-900 dark:text-ink-50">{{ $project['name'] }}</h3>
                            <span class="font-mono text-2xs text-ink-500 dark:text-ink-400">{{ $project['role'] }}</span>
                        </div>
                        <p class="mt-1.5 text-xs leading-relaxed text-ink-700 dark:text-ink-300">{{ $project['outcome'] }}</p>
                        <p class="mt-2 font-mono text-2xs text-ink-500 dark:text-ink-400">{{ implode(' · ', $project['stack']) }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Selected Writing --}}
        @if ($this->selectedWriting->isNotEmpty())
            <section class="mt-8 border-t border-ink-200 pt-7 dark:border-ink-800">
                <h2 class="font-mono text-2xs font-semibold uppercase tracking-widest text-signal-700 dark:text-signal-400">
                    {{ __('Selected technical writing') }}
                </h2>
                <ul class="mt-3 space-y-2 text-xs">
                    @foreach ($this->selectedWriting as $post)
                        <li class="flex flex-wrap items-baseline justify-between gap-2">
                            <a href="{{ route('blog.show', $post) }}" wire:navigate class="font-medium text-ink-900 hover:text-signal-700 dark:text-ink-100 dark:hover:text-signal-400">
                                {{ $post->title }}
                            </a>
                            <span class="font-mono text-2xs text-ink-500 dark:text-ink-400">{{ $post->published_at?->isoFormat('MMM YYYY') }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
</div>
