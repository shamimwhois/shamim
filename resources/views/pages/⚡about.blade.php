<?php

use App\Data\AuthorProfile;
use App\Data\PostMetrics;
use App\Models\Post;
use App\Services\SiteSettings;
use App\Support\Seo;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The about page.
 *
 * Deliberately not a résumé. A CV lists what you did; this page explains how
 * decisions get made, which is what a hiring manager or peer wants to know
 * before deciding whether to read the writing, download the CV, or send an inquiry.
 *
 * Structure:
 *   01 Intro          — bio, quick jumps, single framed portrait, smart CV CTA, key stats
 *   02 Why hire me    — claims you can verify against the rest of the page
 *   03 How I work     — operating principles and at-a-glance hiring facts
 *   04 Capabilities   — six production domains
 *   05 Experience     — career timeline, newest employer first
 *   06 Selected work  — outcome-first project summaries
 *   07 Recent writing — latest published posts (shown when published work exists)
 *   08 Get in touch   — availability, direct email, social links, and structured inquiry form
 */
new #[Title('About')] class extends Component
{
    public function mount(): void
    {
        $profile = $this->profile();

        $sameAs = array_values(array_filter([
            $profile->link('github')['url'] ?? null,
            $profile->link('linkedin')['url'] ?? null,
            $profile->link('x')['url'] ?? null,
        ]));

        app(Seo::class)
            ->set([
                'title' => 'About '.$profile->name,
                'description' => $profile->bio,
                'canonical' => route('about'),
                'type' => 'profile',
                'authorName' => $profile->name,
            ])
            ->addSchema([
                '@type' => 'Person',
                'name' => $profile->name,
                'jobTitle' => $profile->role,
                'description' => $profile->bio,
                'url' => route('about'),
                'sameAs' => $sameAs,
            ]);
    }

    /**
     * The author profile, hydrated from config and live Admin settings.
     */
    public function profile(): AuthorProfile
    {
        return AuthorProfile::fromConfig();
    }

    public function settings(): SiteSettings
    {
        return app(SiteSettings::class);
    }

    /**
     * How I work — the operating principles.
     *
     * @return array<int, array{title: string, body: string}>
     */
    public function principles(): array
    {
        return [
            [
                'title' => 'Make the wrong thing hard to do',
                'body' => 'A convention nobody can violate beats a convention everyone agrees with. Constraints that live in the type system, the query layer, or the build pipeline keep working when the team is tired.',
            ],
            [
                'title' => 'Read the query plan before arguing about the abstraction',
                'body' => 'Most performance debates are really debates about measurements nobody took. The database will tell you what is slow if you ask it directly.',
            ],
            [
                'title' => 'Write it down while the reasoning is still recoverable',
                'body' => 'An architecture decision record costs twenty minutes and saves the next engineer a week of archaeology. The value is not the decision — it is the constraint that forced it.',
            ],
            [
                'title' => 'Delete code before adding a flag',
                'body' => 'Every configuration branch doubles the surface you have to test. Most features are not optional; they are just unloved, and the honest move is removal.',
            ],
            [
                'title' => 'Optimise for the second year',
                'body' => 'Shipping is the easy part. Almost everything that makes a system expensive later was a reasonable decision made in the first month.',
            ],
            [
                'title' => 'Leave the codebase friendlier than you found it',
                'body' => 'Not a rewrite. One clearer name, one test that was missing, one comment that explains why rather than what.',
            ],
        ];
    }

    /**
     * Why hire me — concrete value claims.
     *
     * @return array<int, array{title: string, body: string}>
     */
    public function reasons(): array
    {
        $years = $this->profile()->yearsOfExperience;

        return [
            [
                'title' => 'I close loops',
                'body' => 'Most teams do not lack talent; they lack someone who finishes. Feature, tests, docs, deploy, monitor — the work is done when the pager stays quiet, not when the pull request merges.',
            ],
            [
                'title' => 'Hiring for year two, not the launch',
                'body' => 'Almost everything that makes a system expensive later was a reasonable decision in month one. You get the migrations, dashboards and runbooks that still read well when the original author is on holiday.',
            ],
            [
                'title' => 'Backend depth where it fails at 3am',
                'body' => "Postgres query plans, Redis semantics, queue backpressure, cache invalidation — the parts of an application that break overnight are the parts I have spent {$years} years specialising in.",
            ],
            [
                'title' => 'Breadth at the edges, on purpose',
                'body' => 'TypeScript, Go, Kubernetes and Terraform where the job needs them — enough to own a problem from model to ingress without pretending to be a specialist in six stacks at once.',
            ],
            [
                'title' => 'Writes like an engineer',
                'body' => 'Design docs, decision records and incident reviews the next engineer can follow without a walkthrough. The writing on this site is the same habit, not a performance of it.',
            ],
            [
                'title' => 'Honest by default',
                'body' => 'If a feature should not exist, I say so before you pay for it. The most expensive consultant in the room is the one whose answer is always yes.',
            ],
        ];
    }

    /**
     * Current focus areas and HR quick facts.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function focus(): array
    {
        $profile = $this->profile();
        $settings = $this->settings();

        return [
            ['label' => 'Primary stack', 'value' => 'Laravel, PHP 8.4, PostgreSQL, Redis'],
            ['label' => 'Comfortable in', 'value' => 'TypeScript, Go, Kubernetes, Terraform'],
            ['label' => 'Worked on', 'value' => 'Payments, developer tooling, public APIs'],
            ['label' => 'Based in', 'value' => $profile->location],
            ['label' => 'Work preference', 'value' => $settings->workPreference()],
            ['label' => 'Timezone', 'value' => $settings->timezone()],
            ['label' => 'Response time', 'value' => $settings->responseSla()],
            ['label' => 'Experience', 'value' => $profile->yearsOfExperience.' years'],
        ];
    }

    /**
     * Recent published posts, to close the loop between the bio and the work.
     *
     * @return Collection<int, Post>
     */
    #[Computed]
    public function recentPosts(): Collection
    {
        return Post::query()
            ->cardColumns()
            ->published()
            ->recent()
            ->with(['category:id,name,slug', 'tags:id,name,slug'])
            ->withCount(['comments' => fn ($query) => $query->approved()])
            ->limit(6)
            ->get();
    }

    /**
     * Site-wide content metrics.
     */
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
@endphp

<div>
    {{-- ================================================================== --
     | 01 — Intro
     --}}
    <section id="about-intro" class="relative scroll-mt-28 border-b border-ink-200 dark:border-ink-800" aria-labelledby="about-hero-heading">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 grid-field"></div>

        <div class="shell relative py-16 sm:py-20 lg:py-24">
            <div class="grid items-center gap-12 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-16">
                <div>
                    <x-app.ui.section-marker
                        :number="1"
                        :label="$profile->location"
                        accent
                    />

                    <h1
                        id="about-hero-heading"
                        class="mt-7 text-4xl font-semibold leading-[1.06] tracking-tightest text-ink-900 sm:text-5xl dark:text-ink-50"
                    >
                        {{ $profile->name }}
                        <span class="mt-2.5 block text-xl font-normal leading-snug tracking-tight text-ink-600 sm:text-2xl dark:text-ink-400">
                            {{ $profile->role }}
                        </span>
                    </h1>

                    <p class="mt-6 max-w-2xl text-base leading-relaxed text-ink-700 sm:text-lg dark:text-ink-300">
                        {{ $profile->bio }}
                    </p>

                    <nav aria-label="{{ __('Page sections') }}" class="mt-6 flex flex-wrap gap-x-5 gap-y-2 font-mono text-xs">
                        <a href="#about-experience" class="focus-ring text-ink-600 underline-offset-4 transition-colors hover:text-signal-700 hover:underline dark:text-ink-400 dark:hover:text-signal-400">
                            {{ __('Experience') }}
                        </a>
                        <a href="#about-work" class="focus-ring text-ink-600 underline-offset-4 transition-colors hover:text-signal-700 hover:underline dark:text-ink-400 dark:hover:text-signal-400">
                            {{ __('Selected work') }}
                        </a>
                        @if ($this->recentPosts->isNotEmpty())
                            <a href="#about-writing" class="focus-ring text-ink-600 underline-offset-4 transition-colors hover:text-signal-700 hover:underline dark:text-ink-400 dark:hover:text-signal-400">
                                {{ __('Recent writing') }}
                            </a>
                        @else
                            <a href="{{ route('blog.index') }}" wire:navigate class="focus-ring text-ink-600 underline-offset-4 transition-colors hover:text-signal-700 hover:underline dark:text-ink-400 dark:hover:text-signal-400">
                                {{ __('Writing') }}
                            </a>
                        @endif
                        <a href="#about-contact" class="focus-ring text-ink-600 underline-offset-4 transition-colors hover:text-signal-700 hover:underline dark:text-ink-400 dark:hover:text-signal-400">
                            {{ __('Get in touch') }}
                        </a>
                    </nav>

                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <a
                            href="#about-work"
                            class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md bg-signal-600 px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                        >
                            {{ __('Selected work') }}
                            <span aria-hidden="true">&darr;</span>
                        </a>

                        @if ($cv['visible'])
                            <a
                                href="{{ $cv['url'] }}"
                                @if ($cv['external']) target="_blank" rel="noopener noreferrer" @elseif ($cv['mode'] === 'resume') wire:navigate @endif
                                class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md border border-ink-300 bg-white px-5 py-2.5 text-sm font-medium text-ink-800 transition-colors hover:border-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100 dark:hover:border-ink-400"
                            >
                                <flux:icon name="{{ $cv['mode'] === 'uploaded' ? 'arrow-down-tray' : 'document-text' }}" class="size-4 text-signal-600 dark:text-signal-400" />
                                {{ $cv['label'] }}
                            </a>
                        @endif

                        @if (! $cv['visible'] || $cv['mode'] !== 'resume')
                            <a
                                href="{{ route('resume') }}"
                                wire:navigate
                                class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md border border-transparent px-4 py-2.5 font-mono text-xs font-medium text-ink-700 transition-colors hover:text-signal-700 dark:text-ink-300 dark:hover:text-signal-400"
                            >
                                {{ __('View Resume') }}
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        @endif
                    </div>

                    <div class="mt-7 flex items-center gap-1">
                        @foreach (['github', 'linkedin', 'x'] as $network)
                            @if ($link = $profile->link($network))
                                <a
                                    href="{{ $link['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer me"
                                    aria-label="{{ $link['label'] }}"
                                    class="focus-ring rounded-md p-2.5 text-ink-500 transition-colors hover:bg-ink-100 hover:text-signal-700 dark:text-ink-400 dark:hover:bg-ink-900 dark:hover:text-signal-400"
                                >
                                    <x-app.ui.social-icon :network="$network" class="size-[18px]" />
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>

                <figure class="mx-auto w-full max-w-md lg:max-w-none">
                    <div
                        data-depth-card
                        class="overflow-hidden rounded-xl border border-ink-200 bg-ink-100/70 p-4 dark:border-ink-800 dark:bg-ink-900/70"
                    >
                        <img
                            src="{{ asset('images/darkmode.webp') }}"
                            alt="{{ $profile->name }}"
                            width="1502"
                            height="1047"
                            loading="eager"
                            fetchpriority="high"
                            decoding="async"
                            class="aspect-[4/3] w-full rounded-lg object-contain"
                        />
                    </div>
                    <figcaption class="mt-3 flex items-center justify-between gap-4 font-mono text-2xs text-ink-500 dark:text-ink-400">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="size-1.5 rounded-full {{ $availabilityStatus->dotClass() }}" aria-hidden="true"></span>
                            {{ $profile->availability }}
                        </span>
                        <span class="tabular-nums">{{ $profile->yearsOfExperience }} yrs</span>
                    </figcaption>
                </figure>
            </div>
        </div>
    </section>

    <x-app.ui.stat-band :stats="$profile->stats" />

    {{-- ================================================================== --
     | 02 — Why hire me
     --}}
    <div id="about-why" class="scroll-mt-28 border-b border-ink-200 dark:border-ink-800">
        <x-app.ui.why-hire-me
            :number="2"
            :reasons="$this->reasons()"
            ctaHref="#about-contact"
        />
    </div>

    {{-- ================================================================== --
     | 03 — How I work
     --}}
    <section id="about-principles" class="scroll-mt-28 border-b border-ink-200 py-20 sm:py-24 dark:border-ink-800" aria-labelledby="principles-heading">
        <div class="shell">
            <x-app.ui.section-marker :number="3" label="How I work" />

            <div class="mt-10 grid items-start gap-12 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-16">
                <div class="lg:sticky lg:top-24">
                    <h2 id="principles-heading" class="text-3xl font-semibold tracking-tightest text-ink-900 dark:text-ink-50">
                        {{ __('The defaults I keep coming back to') }}
                    </h2>

                    <p class="mt-4 text-base leading-relaxed text-ink-600 dark:text-ink-400">
                        {{ __('Six engineering habits learned the expensive way — when a trade-off is close, these are what break the tie.') }}
                    </p>

                    <dl class="mt-8 grid gap-x-6 gap-y-4 rounded-xl border border-ink-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-1 dark:border-ink-800 dark:bg-ink-900/60">
                        @foreach ($this->focus() as $fact)
                            <div class="flex flex-col gap-0.5">
                                <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">
                                    {{ $fact['label'] }}
                                </dt>
                                <dd class="text-sm font-medium text-ink-900 dark:text-ink-100">
                                    {{ $fact['value'] }}
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <ol class="grid gap-px overflow-hidden rounded-lg border border-ink-200 bg-ink-200 sm:grid-cols-2 dark:border-ink-800 dark:bg-ink-800">
                    @foreach ($this->principles() as $index => $principle)
                        <li
                            data-reveal
                            class="group bg-white p-6 transition-colors hover:bg-ink-50 dark:bg-ink-950 dark:hover:bg-ink-900/60"
                        >
                            <span class="font-mono text-2xs tabular-nums text-signal-700 dark:text-signal-400">
                                {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}
                            </span>
                            <h3 class="mt-3 text-base font-semibold tracking-tight text-ink-900 transition-colors group-hover:text-signal-700 dark:text-ink-50 dark:group-hover:text-signal-400">
                                {{ $principle['title'] }}
                            </h3>
                            <p class="mt-2.5 text-sm leading-relaxed text-ink-600 dark:text-ink-400">
                                {{ $principle['body'] }}
                            </p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>

    {{-- ================================================================== --
     | 04 — Capabilities
     --}}
    <section id="about-capabilities" class="scroll-mt-28 border-b border-ink-200 py-20 sm:py-24 dark:border-ink-800" aria-labelledby="expertise-heading">
        <div class="shell">
            <x-app.ui.section-marker :number="4" label="Capabilities" />

            <div class="mt-6 max-w-2xl">
                <h2 id="expertise-heading" class="text-3xl font-semibold tracking-tightest text-ink-900 sm:text-4xl dark:text-ink-50">
                    {{ __('Where the years went') }}
                </h2>
                <p class="mt-4 text-base leading-relaxed text-ink-600 dark:text-ink-400">
                    {{ __('Production depth across the Laravel platform, relational databases, and the observability tooling that keeps systems legible.') }}
                </p>
            </div>

            <ul class="mt-12 grid list-none gap-px overflow-hidden rounded-lg border border-ink-200 bg-ink-200 p-0 sm:grid-cols-2 lg:grid-cols-3 dark:border-ink-800 dark:bg-ink-800">
                @foreach ($profile->expertise as $index => $item)
                    <li
                        data-reveal
                        class="flex flex-col bg-white p-6 dark:bg-ink-950"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span class="grid size-9 place-items-center rounded-md border border-ink-200 bg-ink-50 text-signal-700 dark:border-ink-800 dark:bg-ink-900 dark:text-signal-400">
                                <flux:icon :name="$item['icon']" class="size-4" variant="outline" />
                            </span>
                            <span class="font-mono text-2xs tabular-nums text-ink-500 dark:text-ink-400">
                                {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}
                            </span>
                        </div>

                        <h3 class="mt-5 text-base font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                            {{ $item['title'] }}
                        </h3>

                        <p class="mt-2.5 text-sm leading-relaxed text-ink-600 dark:text-ink-400">
                            {{ $item['description'] }}
                        </p>

                        <ul class="mt-auto flex flex-wrap gap-1.5 pt-5">
                            @foreach ($item['tags'] as $tag)
                                <li class="rounded border border-ink-200 bg-ink-50 px-2 py-0.5 font-mono text-2xs text-ink-600 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-400">
                                    {{ $tag }}
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- ================================================================== --
     | 05 — Experience
     --}}
    <section id="about-experience" class="scroll-mt-28 border-b border-ink-200 py-20 sm:py-24 dark:border-ink-800" aria-labelledby="experience-heading">
        <div class="shell">
            <x-app.ui.section-marker :number="5" label="Experience" />

            <div class="mt-6 flex flex-wrap items-end justify-between gap-4">
                <div class="max-w-2xl">
                    <h2 id="experience-heading" class="text-3xl font-semibold tracking-tightest text-ink-900 sm:text-4xl dark:text-ink-50">
                        {{ __('Career timeline') }}
                    </h2>
                    <p class="mt-4 text-base leading-relaxed text-ink-600 dark:text-ink-400">
                        {{ __(':years years building and operating production backend systems, newest employer first.', ['years' => $profile->yearsOfExperience]) }}
                    </p>
                </div>

                <a
                    href="{{ route('resume') }}"
                    wire:navigate
                    class="focus-ring inline-flex items-center gap-1.5 font-mono text-xs font-medium text-signal-700 transition-colors hover:text-signal-600 dark:text-signal-400 dark:hover:text-signal-300"
                >
                    {{ __('Printable resume') }}
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>

            <div class="mt-12 divide-y divide-ink-200 border-y border-ink-200 dark:divide-ink-800 dark:border-ink-800">
                @foreach ($profile->experience as $employer)
                    <article
                        data-reveal
                        class="grid gap-8 py-10 lg:grid-cols-[minmax(0,16rem)_minmax(0,1fr)] lg:gap-12"
                    >
                        <div>
                            <h3 class="text-xl font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                                {{ $employer['company'] }}
                            </h3>
                            <p class="mt-2 inline-flex rounded border border-ink-200 bg-ink-50 px-2.5 py-1 font-mono text-2xs uppercase tracking-wider text-ink-600 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-400">
                                {{ $employer['period'] }}
                            </p>
                        </div>

                        <div class="space-y-8">
                            @foreach ($employer['roles'] as $role)
                                <div>
                                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                                        <h4 class="text-base font-semibold tracking-tight text-ink-900 sm:text-lg dark:text-ink-50">
                                            {{ $role['title'] }}
                                        </h4>
                                        <span class="font-mono text-xs text-ink-500 dark:text-ink-400">
                                            {{ $role['period'] }}
                                        </span>
                                    </div>

                                    <ul class="mt-4 space-y-4">
                                        @foreach ($role['highlights'] as $highlight)
                                            <li class="border-l-2 border-ink-200 pl-4 dark:border-ink-800">
                                                <p class="text-sm leading-relaxed text-ink-700 dark:text-ink-300">
                                                    {{ $highlight['text'] }}
                                                </p>
                                                <div class="mt-2 flex flex-wrap gap-1.5">
                                                    @foreach ($highlight['stack'] as $tech)
                                                        <span class="rounded border border-ink-200 bg-ink-50 px-2 py-0.5 font-mono text-2xs text-ink-600 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-400">
                                                            {{ $tech }}
                                                        </span>
                                                    @endforeach
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ================================================================== --
     | 06 — Selected work
     --}}
    <section id="about-work" class="scroll-mt-28 border-b border-ink-200 py-20 sm:py-24 dark:border-ink-800" aria-labelledby="work-heading">
        <div class="shell">
            <x-app.ui.section-marker :number="6" label="Selected work" />

            <div class="mt-6 max-w-2xl">
                <h2 id="work-heading" class="text-3xl font-semibold tracking-tightest text-ink-900 sm:text-4xl dark:text-ink-50">
                    {{ __('Systems shipped') }}
                </h2>
                <p class="mt-4 text-base leading-relaxed text-ink-600 dark:text-ink-400">
                    {{ __('Outcome first, mechanism second. Representative projects from production teams.') }}
                </p>
            </div>

            <div class="mt-12 grid gap-5 md:grid-cols-2">
                @foreach ($profile->projects as $index => $project)
                    <article
                        data-reveal
                        data-depth-card
                        class="flex flex-col rounded-lg border border-ink-200 bg-white p-6 lg:p-8 dark:border-ink-800 dark:bg-ink-950"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <p class="font-mono text-2xs uppercase tracking-widest text-signal-700 dark:text-signal-400">
                                {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }} &middot; {{ $project['role'] }}
                            </p>

                            @if (filled($project['url']))
                                <a
                                    href="{{ $project['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer nofollow"
                                    class="focus-ring inline-flex shrink-0 items-center gap-1 rounded border border-ink-300 px-2.5 py-1 font-mono text-2xs uppercase tracking-wide text-ink-700 transition-colors hover:border-signal-600 hover:text-signal-700 dark:border-ink-700 dark:text-ink-200 dark:hover:border-signal-400 dark:hover:text-signal-400"
                                >
                                    {{ __('View') }}
                                    <span aria-hidden="true">&#8599;</span>
                                </a>
                            @endif
                        </div>

                        <div class="mt-3 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="text-xl font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                                {{ $project['name'] }}
                            </h3>
                            @if (! empty($project['metric']))
                                <span class="rounded border border-signal-300/70 bg-signal-50/70 px-2 py-0.5 font-mono text-2xs font-semibold text-signal-800 dark:border-signal-800/70 dark:bg-signal-950/50 dark:text-signal-300">
                                    {{ $project['metric'] }}
                                </span>
                            @endif
                        </div>

                        <p class="mt-3 text-sm leading-relaxed text-ink-600 dark:text-ink-400">
                            {{ $project['summary'] }}
                        </p>

                        <p class="mt-4 border-l-2 border-signal-600 pl-3.5 text-sm leading-relaxed text-ink-800 dark:border-signal-500 dark:text-ink-200">
                            {{ $project['outcome'] }}
                        </p>

                        <ul class="mt-auto flex flex-wrap gap-1.5 pt-6">
                            @foreach ($project['stack'] as $tech)
                                <li class="rounded border border-ink-200 bg-ink-50 px-2 py-0.5 font-mono text-2xs text-ink-600 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-400">
                                    {{ $tech }}
                                </li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ================================================================== --
     | 07 — Recent writing
     --}}
    @if ($this->recentPosts->isNotEmpty())
        <section id="about-writing" class="scroll-mt-28 border-b border-ink-200 py-20 sm:py-24 dark:border-ink-800" aria-labelledby="recent-heading">
            <div class="shell">
                <x-app.ui.section-marker :number="7" label="Recent writing" />

                <div class="mt-6 flex flex-wrap items-end justify-between gap-4">
                    <div class="max-w-2xl">
                        <h2 id="recent-heading" class="text-3xl font-semibold tracking-tightest text-ink-900 sm:text-4xl dark:text-ink-50">
                            {{ __('Thinking in public') }}
                        </h2>
                        <p class="mt-3 text-base leading-relaxed text-ink-600 dark:text-ink-400">
                            {{ __('Notes on database queries, queues, architecture decisions, and keeping systems understandable.') }}
                        </p>
                    </div>

                    <a
                        href="{{ route('blog.index') }}"
                        wire:navigate
                        class="focus-ring inline-flex items-center gap-1.5 font-mono text-xs font-medium text-signal-700 transition-colors hover:text-signal-600 dark:text-signal-400 dark:hover:text-signal-300"
                    >
                        {{ __('All :count posts', ['count' => $this->metrics->publishedPosts]) }}
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>

                <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($this->recentPosts as $post)
                        <x-app.ui.post.card :post="$post" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ================================================================== --
     | 08 — Contact
     --}}
    <section id="about-contact" class="scroll-mt-28 py-20 sm:py-24" aria-labelledby="contact-heading">
        <div class="shell">
            <div class="grid gap-12 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:items-start">
                <div>
                    <x-app.ui.section-marker :number="8" label="Get in touch" />

                    <h2 id="contact-heading" class="mt-6 text-3xl font-semibold tracking-tightest text-ink-900 dark:text-ink-50">
                        {{ $profile->availability }}
                    </h2>

                    <p class="mt-4 text-base leading-relaxed text-ink-600 dark:text-ink-400">
                        {{ __('Use the inquiry form for hiring, advisory, or speaking requests, or email directly. Typical response time: :sla.', ['sla' => $settings->responseSla()]) }}
                    </p>

                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        @if ($email = $profile->link('email'))
                            <a
                                href="{{ $email['url'] }}"
                                class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md bg-signal-600 px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                            >
                                {{ str_replace('mailto:', '', $email['url']) }}
                            </a>
                        @endif

                        @if ($cv['visible'])
                            <a
                                href="{{ $cv['url'] }}"
                                @if ($cv['external']) target="_blank" rel="noopener noreferrer" @elseif ($cv['mode'] === 'resume') wire:navigate @endif
                                class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-md border border-ink-300 bg-white px-4 py-2 text-sm font-medium text-ink-800 transition-colors hover:border-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100 dark:hover:border-ink-400"
                            >
                                {{ $cv['label'] }}
                            </a>
                        @endif

                        @foreach (['github', 'linkedin', 'x'] as $network)
                            @if ($link = $profile->link($network))
                                <a
                                    href="{{ $link['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer me"
                                    class="focus-ring inline-flex min-h-11 items-center rounded-md border border-ink-300 bg-white px-4 py-2 text-sm font-medium text-ink-800 transition-colors hover:border-ink-900 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-100 dark:hover:border-ink-400"
                                >
                                    {{ $link['label'] }}
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>

                <div>
                    <livewire:contact-form />
                </div>
            </div>
        </div>
    </section>
</div>
