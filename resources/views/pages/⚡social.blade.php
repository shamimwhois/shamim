<?php

use App\Data\AuthorProfile;
use App\Data\PostMetrics;
use App\Enums\AccountPermission;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Support\ContentCache;
use App\Support\Seo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Unified Social Hub & Community Stream.
 *
 * Consolidates all verified social profiles, direct channels, RSS feed, and the
 * live published writing & reader-discussion stream into a single public page.
 */
new #[Title('Social')] class extends Component
{
    /** Cards added per page when loading more. */
    private const PAGE_SIZE = 6;

    /** Hard ceiling for rendered cards per stream request. */
    private const MAX_VISIBLE = 60;

    /** Active category slug; empty string = all categories. Bound to `?category=`. */
    #[Url(except: '')]
    public string $category = '';

    /** Active tag slug; empty string = all tags. Bound to `?tag=`. */
    #[Url(except: '')]
    public string $tag = '';

    /** Stream ordering: latest | popular | discussed. Bound to `?sort=`. */
    #[Url(except: 'latest')]
    public string $sort = 'latest';

    /** Search query across post titles, excerpts, and body. Bound to `?q=`. */
    #[Url(except: '')]
    public string $q = '';

    /** How many matching posts the stream currently renders. */
    #[Locked]
    public int $visible = self::PAGE_SIZE;

    public function mount(): void
    {
        if (! in_array($this->sort, ['latest', 'popular', 'discussed'], true)) {
            $this->sort = 'latest';
        }

        if ($this->category !== '' && ! Category::query()->where('slug', $this->category)->where('posts_count', '>', 0)->exists()) {
            $this->category = '';
        }

        if ($this->tag !== '' && ! Tag::query()->where('slug', $this->tag)->where('posts_count', '>', 0)->exists()) {
            $this->tag = '';
        }

        $this->syncSeo();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['category', 'tag', 'sort', 'q'], true)) {
            if (! in_array($this->sort, ['latest', 'popular', 'discussed'], true)) {
                $this->sort = 'latest';
            }

            $this->visible = self::PAGE_SIZE;
            $this->syncSeo();
        }
    }

    public function selectCategory(string $slug): void
    {
        $this->category = $this->category === $slug ? '' : $slug;
        $this->visible = self::PAGE_SIZE;
        $this->syncSeo();
    }

    public function selectTag(string $slug): void
    {
        $this->tag = $this->tag === $slug ? '' : $slug;
        $this->visible = self::PAGE_SIZE;
        $this->syncSeo();
    }

    public function loadMore(): void
    {
        $this->visible = min(self::MAX_VISIBLE, max(self::PAGE_SIZE, $this->visible) + self::PAGE_SIZE);
    }

    public function clearFilters(): void
    {
        $this->category = '';
        $this->tag = '';
        $this->sort = 'latest';
        $this->q = '';
        $this->visible = self::PAGE_SIZE;
        $this->syncSeo();
    }

    public function hasActiveFilters(): bool
    {
        return $this->category !== ''
            || $this->tag !== ''
            || $this->sort !== 'latest'
            || trim($this->q) !== '';
    }

    public function profile(): AuthorProfile
    {
        return AuthorProfile::fromConfig();
    }

    #[Computed]
    public function metrics(): PostMetrics
    {
        return PostMetrics::forSite();
    }

    #[Computed]
    public function authorCount(): int
    {
        return ContentCache::flexible('social.author_count', 300, 1800, fn (): int => Post::query()
            ->published()
            ->distinct('user_id')
            ->count('user_id'));
    }

    #[Computed]
    public function totalMatching(): int
    {
        return $this->filteredQuery()->count();
    }

    /**
     * @return Collection<int, Post>
     */
    #[Computed]
    public function visiblePosts(): Collection
    {
        $query = $this->filteredQuery()
            ->cardColumns()
            ->with([
                'user:id,name',
                'category:id,name,slug',
                'tags:id,name,slug',
            ])
            ->withCount(['comments' => fn ($q) => $q->approved()]);

        match ($this->sort) {
            'popular' => $query->orderByDesc('view_count')->orderByDesc('published_at'),
            'discussed' => $query->orderByDesc('comments_count')->orderByDesc('published_at'),
            default => $query->recent(),
        };

        return $query->limit(min(self::MAX_VISIBLE, max(self::PAGE_SIZE, $this->visible)))->get();
    }

    public function hasMore(): bool
    {
        return $this->totalMatching > $this->visiblePosts->count();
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
    public function popularTags(): Collection
    {
        return Tag::query()
            ->popular()
            ->where('posts_count', '>', 0)
            ->limit(12)
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function authors(): Collection
    {
        return User::query()
            ->select(['users.id', 'users.name'])
            ->withCount(['posts as published_posts_count' => fn ($q) => $q->published()])
            ->withSum(['posts as published_views_sum' => fn ($q) => $q->published()], 'view_count')
            ->whereHas('posts', fn ($q) => $q->published())
            ->orderByDesc('published_posts_count')
            ->orderByDesc('published_views_sum')
            ->limit(5)
            ->get();
    }

    /**
     * @return Builder<Post>
     */
    private function filteredQuery(): Builder
    {
        return Post::query()
            ->published()
            ->when(
                $this->category !== '',
                fn (Builder $query) => $query->inCategory($this->category),
            )
            ->when(
                $this->tag !== '',
                fn (Builder $query) => $query->withTag($this->tag),
            )
            ->when(
                trim($this->q) !== '',
                fn (Builder $query) => $query->search($this->q),
            );
    }

    private function syncSeo(): void
    {
        $profile = $this->profile();
        $sameAs = array_values(array_filter([
            $profile->link('github')['url'] ?? null,
            $profile->link('linkedin')['url'] ?? null,
            $profile->link('x')['url'] ?? null,
        ]));

        app(Seo::class)
            ->set([
                'title' => 'Social',
                'description' => 'Official social profiles, direct channels, RSS feed, and live engineering discussions for '.$profile->name.'.',
                'canonical' => route('social.index'),
                'noindex' => $this->hasActiveFilters(),
            ])
            ->addSchema([
                '@type' => 'CollectionPage',
                'name' => 'Social — '.$profile->name,
                'url' => route('social.index'),
                'mainEntity' => [
                    '@type' => 'Person',
                    'name' => $profile->name,
                    'sameAs' => $sameAs,
                ],
            ]);
    }
}; ?>

@php
    $profile = $this->profile();
    $emailLink = $profile->link('email');
    $emailAddress = $emailLink ? str_replace('mailto:', '', (string) $emailLink['url']) : '';

    $socialCards = array_values(array_filter([
        ($github = $profile->link('github')) ? [
            'network' => 'github',
            'label' => 'GitHub',
            'handle' => $github['handle'] ? '@'.$github['handle'] : preg_replace('#^https?://#', '', (string) $github['url']),
            'note' => __('Open-source Laravel packages, architecture benchmarks, and code.'),
            'url' => $github['url'],
            'cta' => __('Open GitHub'),
            'external' => true,
        ] : null,
        ($linkedin = $profile->link('linkedin')) ? [
            'network' => 'linkedin',
            'label' => 'LinkedIn',
            'handle' => preg_replace('#^https?://(www\.)?#', '', (string) $linkedin['url']),
            'note' => __('Senior & Staff Laravel career updates, referrals, and hiring.'),
            'url' => $linkedin['url'],
            'cta' => __('Connect on LinkedIn'),
            'external' => true,
        ] : null,
        ($xLink = $profile->link('x')) ? [
            'network' => 'x',
            'label' => 'X (Twitter)',
            'handle' => $xLink['handle'] ?: preg_replace('#^https?://#', '', (string) $xLink['url']),
            'note' => __('Short production SQL notes, Laravel 13 tips, and security findings.'),
            'url' => $xLink['url'],
            'cta' => __('Follow on X'),
            'external' => true,
        ] : null,
    ]));
@endphp

<div>
    {{-- ================================================================== --}}
    {{-- 01 — Official Social Channels & Live Metrics                       --}}
    {{-- ================================================================== --}}
    <section class="relative border-b border-ink-200 dark:border-ink-800" aria-labelledby="social-heading">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 grid-field"></div>

        <div class="shell relative py-14 lg:py-18">
            <x-app.ui.section-marker :number="1" label="Social" accent />

            <div class="mt-7 grid items-end gap-10 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-14">
                <div>
                    <h1 id="social-heading" class="max-w-3xl text-4xl font-semibold leading-[1.06] tracking-tightest text-ink-900 sm:text-5xl dark:text-ink-50">
                        {{ __('Social channels & community stream.') }}
                    </h1>

                    <p class="mt-5 max-w-2xl text-base leading-relaxed text-ink-600 dark:text-ink-300">
                        {{ __('Every verified social profile, direct contact channel, RSS feed, and active engineering discussion collected in one place.') }}
                    </p>
                </div>

                <dl class="grid grid-cols-3 gap-px overflow-hidden rounded-lg border border-ink-200 bg-ink-200 dark:border-ink-800 dark:bg-ink-800">
                    <div class="bg-white p-4 dark:bg-ink-950">
                        <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('Published') }}</dt>
                        <dd class="mt-2 font-mono text-2xl font-semibold tabular-nums text-ink-900 dark:text-ink-50">
                            {{ number_format($this->metrics->publishedPosts) }}
                        </dd>
                    </div>
                    <div class="bg-white p-4 dark:bg-ink-950">
                        <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('Comments') }}</dt>
                        <dd class="mt-2 font-mono text-2xl font-semibold tabular-nums text-signal-700 dark:text-signal-400">
                            {{ number_format($this->metrics->totalComments) }}
                        </dd>
                    </div>
                    <div class="bg-white p-4 dark:bg-ink-950">
                        <dt class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">{{ __('Authors') }}</dt>
                        <dd class="mt-2 font-mono text-2xl font-semibold tabular-nums text-ink-900 dark:text-ink-50">
                            {{ number_format($this->authorCount) }}
                        </dd>
                    </div>
                </dl>
            </div>

            {{-- Verified Social Profile Cards --}}
            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($socialCards as $card)
                    <a
                        href="{{ $card['url'] }}"
                        target="_blank"
                        rel="noopener noreferrer me"
                        data-depth-card
                        class="focus-ring group flex flex-col rounded-xl border border-ink-200 bg-white p-5 transition-colors hover:border-signal-500/70 dark:border-ink-800 dark:bg-ink-950 dark:hover:border-signal-500/60"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span class="flex size-9 items-center justify-center rounded-md border border-ink-200 bg-ink-50 text-ink-700 transition-colors group-hover:border-signal-500 group-hover:text-signal-700 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-200 dark:group-hover:text-signal-400">
                                <x-app.ui.social-icon :network="$card['network']" class="size-4" />
                            </span>
                            <span class="font-mono text-2xs text-ink-400 transition-transform group-hover:translate-x-0.5 group-hover:text-signal-600 dark:group-hover:text-signal-400" aria-hidden="true">↗</span>
                        </div>

                        <h2 class="mt-4 text-sm font-semibold text-ink-900 dark:text-ink-50">{{ $card['label'] }}</h2>
                        <p class="mt-0.5 truncate font-mono text-2xs text-signal-700 dark:text-signal-400">{{ $card['handle'] }}</p>
                        <p class="mt-2.5 text-xs leading-relaxed text-ink-600 dark:text-ink-400">{{ $card['note'] }}</p>
                    </a>
                @endforeach

                {{-- Direct Email + RSS Card --}}
                <div class="flex flex-col justify-between rounded-xl border border-ink-200 bg-white p-5 dark:border-ink-800 dark:bg-ink-950">
                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="flex size-9 items-center justify-center rounded-md border border-ink-200 bg-ink-50 text-ink-700 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-200">
                                <flux:icon name="envelope" class="size-4" />
                            </span>
                            <a
                                href="{{ route('feed') }}"
                                class="focus-ring rounded border border-ink-200 px-2 py-0.5 font-mono text-[10px] uppercase tracking-wider text-ink-600 transition-colors hover:border-signal-500 hover:text-signal-700 dark:border-ink-800 dark:text-ink-400 dark:hover:text-signal-400"
                            >
                                RSS XML
                            </a>
                        </div>

                        <h2 class="mt-4 text-sm font-semibold text-ink-900 dark:text-ink-50">{{ __('Direct & RSS') }}</h2>
                        @if ($emailAddress !== '')
                            <p class="mt-0.5 truncate font-mono text-2xs text-ink-600 dark:text-ink-400">{{ $emailAddress }}</p>
                        @endif
                        <p class="mt-2.5 text-xs leading-relaxed text-ink-600 dark:text-ink-400">
                            {{ __('Reach out directly for Senior Laravel roles or subscribe via RSS.') }}
                        </p>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        @if ($emailAddress !== '')
                            <button
                                type="button"
                                x-data="{ copied: false }"
                                @click="(navigator.clipboard?.writeText(@js($emailAddress)) ?? Promise.resolve()).catch(() => {}); copied = true; setTimeout(() => copied = false, 2000)"
                                class="focus-ring inline-flex items-center gap-1.5 rounded-md border border-ink-200 bg-ink-50 px-2.5 py-1.5 font-mono text-2xs font-medium text-ink-800 transition-colors hover:border-signal-600 hover:text-signal-700 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-200 dark:hover:text-signal-400"
                            >
                                <span x-show="!copied">{{ __('Copy email') }}</span>
                                <span x-show="copied" x-cloak class="text-signal-600 dark:text-signal-400">{{ __('Copied!') }}</span>
                            </button>
                        @endif

                        <a
                            href="{{ route('home') }}#contact"
                            class="focus-ring inline-flex items-center rounded-md bg-signal-600 px-2.5 py-1.5 font-mono text-2xs font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950"
                        >
                            {{ __('Hire / Contact') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ================================================================== --}}
    {{-- 02 — Community Activity & Discussions Stream                       --}}
    {{-- ================================================================== --}}
    <section class="shell py-14 lg:py-18" aria-labelledby="stream-heading">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <x-app.ui.section-marker :number="2" label="Community stream" />
                <h2 id="stream-heading" class="mt-5 text-2xl font-semibold tracking-tightest text-ink-900 sm:text-3xl dark:text-ink-50">
                    {{ __('Published notes & active discussions.') }}
                </h2>
            </div>

            <a
                href="{{ route('blog.index') }}"
                wire:navigate
                class="focus-ring inline-flex items-center gap-1.5 font-mono text-xs font-medium text-ink-600 transition-colors hover:text-signal-700 dark:text-ink-400 dark:hover:text-signal-400"
            >
                {{ __('Full writing archive') }} &rarr;
            </a>
        </div>

        <div class="mt-8 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_19rem] lg:gap-12">
            {{-- Main stream ------------------------------------------------ --}}
            <div class="min-w-0">
                <div class="flex flex-col gap-3 border-b border-ink-200 pb-5 sm:flex-row sm:items-center sm:justify-between dark:border-ink-800">
                    <div class="relative sm:w-72">
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400 dark:text-ink-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <label class="sr-only" for="social-search">{{ __('Search published posts') }}</label>
                        <input
                            id="social-search"
                            type="search"
                            wire:model.live.debounce.300ms="q"
                            placeholder="{{ __('Search discussions, topics…') }}"
                            class="focus-ring h-10 w-full rounded-md border border-ink-200 bg-white pl-9 pr-4 text-sm text-ink-900 placeholder:text-ink-400 dark:border-ink-800 dark:bg-ink-950 dark:text-ink-50 dark:placeholder:text-ink-500"
                        />
                    </div>

                    <div class="flex items-center gap-1 rounded-md border border-ink-200 p-1 dark:border-ink-800" role="group" aria-label="{{ __('Sort posts') }}">
                        @foreach (['latest' => __('Latest'), 'popular' => __('Popular'), 'discussed' => __('Discussed')] as $key => $label)
                            <button
                                type="button"
                                wire:click="$set('sort', '{{ $key }}')"
                                @class([
                                    'focus-ring min-h-8 rounded px-3 font-mono text-2xs uppercase tracking-widest transition-colors',
                                    'bg-ink-900 text-white dark:bg-ink-100 dark:text-ink-900' => $sort === $key,
                                    'text-ink-600 hover:text-ink-900 dark:text-ink-400 dark:hover:text-ink-100' => $sort !== $key,
                                ])
                                aria-pressed="{{ $sort === $key ? 'true' : 'false' }}"
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400" aria-live="polite">
                        {{ trans_choice(':count matching post|:count matching posts', $this->totalMatching, ['count' => $this->totalMatching]) }}
                        &middot;
                        {{ __('showing :shown', ['shown' => $this->visiblePosts->count()]) }}
                    </p>

                    @if ($this->hasActiveFilters())
                        <button
                            type="button"
                            wire:click="clearFilters"
                            class="focus-ring font-mono text-2xs uppercase tracking-widest text-signal-700 underline-offset-4 hover:underline dark:text-signal-400"
                        >
                            {{ __('Clear filters') }}
                        </button>
                    @endif
                </div>

                {{-- Stream cards --}}
                <div class="mt-6 space-y-5" aria-live="polite">
                    @forelse ($this->visiblePosts as $post)
                        <article
                            wire:key="social-post-{{ $post->id }}"
                            class="card-surface p-5 transition-colors hover:border-ink-300 sm:p-6 dark:hover:border-ink-700"
                        >
                            <header class="flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-full border border-ink-200 bg-ink-100 font-mono text-xs font-semibold text-ink-700 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-200">
                                        {{ $post->user?->initials() ?? 'DF' }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-ink-900 dark:text-ink-50">
                                            {{ $post->user?->name ?? config('portfolio.author.name') }}
                                        </p>
                                        <p class="font-mono text-2xs text-ink-500 dark:text-ink-400">
                                            @if ($post->published_at)
                                                <time datetime="{{ $post->published_at->toIso8601String() }}">
                                                    {{ $post->published_at->diffForHumans() }}
                                                </time>
                                            @endif
                                            &middot;
                                            {{ $post->reading_time }} {{ __('min read') }}
                                        </p>
                                    </div>
                                </div>

                                @if ($post->category)
                                    <button
                                        type="button"
                                        wire:click="selectCategory('{{ $post->category->slug }}')"
                                        class="tag-pill"
                                    >
                                        {{ $post->category->name }}
                                    </button>
                                @endif
                            </header>

                            <div class="mt-4">
                                <h3 class="text-lg font-semibold leading-snug tracking-tight text-ink-900 sm:text-xl dark:text-ink-50">
                                    <a
                                        href="{{ route('blog.show', $post) }}"
                                        wire:navigate
                                        class="focus-ring transition-colors hover:text-signal-700 dark:hover:text-signal-400"
                                    >
                                        {{ $post->title }}
                                    </a>
                                </h3>

                                @if (filled($post->excerpt))
                                    <p class="mt-2.5 text-sm leading-relaxed text-ink-600 dark:text-ink-300">
                                        {{ $post->excerpt }}
                                    </p>
                                @endif

                                @if ($post->tags->isNotEmpty())
                                    <ul class="mt-4 flex flex-wrap gap-1.5">
                                        @foreach ($post->tags as $postTag)
                                            <li wire:key="social-post-{{ $post->id }}-tag-{{ $postTag->id }}">
                                                <button
                                                    type="button"
                                                    wire:click="selectTag('{{ $postTag->slug }}')"
                                                    class="tag-pill"
                                                >
                                                    #{{ $postTag->name }}
                                                </button>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>

                            <footer class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-ink-100 pt-3.5 font-mono text-2xs text-ink-500 dark:border-ink-800 dark:text-ink-400">
                                <div class="flex items-center gap-4 tabular-nums">
                                    <span>{{ number_format((int) $post->view_count) }} {{ __('views') }}</span>
                                    <span>{{ trans_choice(':count comment|:count comments', (int) $post->comments_count, ['count' => (int) $post->comments_count]) }}</span>
                                </div>

                                <a
                                    href="{{ route('blog.show', $post) }}"
                                    wire:navigate
                                    class="focus-ring font-medium text-signal-700 transition-colors hover:text-signal-600 dark:text-signal-400 dark:hover:text-signal-300"
                                >
                                    {{ __('Read & discuss') }} &rarr;
                                </a>
                            </footer>
                        </article>
                    @empty
                        <div class="card-surface grid place-items-center px-6 py-16 text-center">
                            <p class="font-mono text-2xs uppercase tracking-widest text-ink-500 dark:text-ink-400">
                                {{ __('No matching posts') }}
                            </p>
                            <p class="mt-3 max-w-sm text-sm leading-relaxed text-ink-600 dark:text-ink-300">
                                @if ($this->hasActiveFilters())
                                    {{ __('No published posts match the current topic, tag, and search filters.') }}
                                @else
                                    {{ __('Nothing has been published yet. Check back once the first articles go live.') }}
                                @endif
                            </p>

                            @if ($this->hasActiveFilters())
                                <button
                                    type="button"
                                    wire:click="clearFilters"
                                    class="focus-ring mt-6 inline-flex min-h-10 items-center rounded-md border border-ink-300 px-4 py-2 text-sm font-medium text-ink-800 transition-colors hover:border-signal-600 hover:text-signal-700 dark:border-ink-700 dark:text-ink-200 dark:hover:border-signal-400 dark:hover:text-signal-400"
                                >
                                    {{ __('Reset filters') }}
                                </button>
                            @endif
                        </div>
                    @endforelse
                </div>

                @if ($this->hasMore())
                    <div class="mt-8 flex justify-center">
                        <button
                            type="button"
                            wire:click="loadMore"
                            class="focus-ring inline-flex min-h-10 items-center gap-2 rounded-md border border-ink-300 bg-white px-5 py-2 text-sm font-medium text-ink-800 transition-colors hover:border-signal-600 hover:text-signal-700 dark:border-ink-700 dark:bg-ink-950 dark:text-ink-200 dark:hover:border-signal-400 dark:hover:text-signal-400"
                        >
                            {{ __('Load more posts') }}
                        </button>
                    </div>
                @endif
            </div>

            {{-- Context rail ---------------------------------------------- --}}
            <aside class="space-y-6 lg:sticky lg:top-24" aria-label="{{ __('Social stream filters and context') }}">
                {{-- Categories --}}
                <div class="card-surface p-5" aria-labelledby="topics-heading">
                    <h3 id="topics-heading" class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                        {{ __('Categories') }}
                    </h3>

                    <ul class="mt-3 space-y-1">
                        <li>
                            <button
                                type="button"
                                wire:click="$set('category', '')"
                                @class([
                                    'focus-ring flex w-full items-center justify-between rounded-md px-2.5 py-2 text-left text-sm transition-colors',
                                    'bg-ink-100 font-medium text-ink-900 dark:bg-ink-800 dark:text-ink-50' => $category === '',
                                    'text-ink-600 hover:bg-ink-50 hover:text-ink-900 dark:text-ink-300 dark:hover:bg-ink-900 dark:hover:text-ink-100' => $category !== '',
                                ])
                                aria-pressed="{{ $category === '' ? 'true' : 'false' }}"
                            >
                                <span>{{ __('All categories') }}</span>
                                <span class="font-mono text-2xs tabular-nums text-ink-500 dark:text-ink-400">
                                    {{ $this->metrics->publishedPosts }}
                                </span>
                            </button>
                        </li>

                        @foreach ($this->categories as $item)
                            <li wire:key="social-category-{{ $item->id }}">
                                <button
                                    type="button"
                                    wire:click="selectCategory('{{ $item->slug }}')"
                                    @class([
                                        'focus-ring flex w-full items-center justify-between rounded-md px-2.5 py-2 text-left text-sm transition-colors',
                                        'bg-ink-100 font-medium text-ink-900 dark:bg-ink-800 dark:text-ink-50' => $category === $item->slug,
                                        'text-ink-600 hover:bg-ink-50 hover:text-ink-900 dark:text-ink-300 dark:hover:bg-ink-900 dark:hover:text-ink-100' => $category !== $item->slug,
                                    ])
                                    aria-pressed="{{ $category === $item->slug ? 'true' : 'false' }}"
                                >
                                    <span class="truncate">{{ $item->name }}</span>
                                    <span class="font-mono text-2xs tabular-nums text-ink-500 dark:text-ink-400">
                                        {{ $item->posts_count }}
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>

                {{-- Popular tags --}}
                @if ($this->popularTags->isNotEmpty())
                    <div class="card-surface p-5" aria-labelledby="tags-heading">
                        <h3 id="tags-heading" class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                            {{ __('Popular tags') }}
                        </h3>

                        <ul class="mt-3 flex flex-wrap gap-1.5">
                            @foreach ($this->popularTags as $item)
                                <li wire:key="social-tag-{{ $item->id }}">
                                    <button
                                        type="button"
                                        wire:click="selectTag('{{ $item->slug }}')"
                                        @class([
                                            'tag-pill focus-ring',
                                            'border-signal-600 bg-signal-50 text-signal-800 dark:border-signal-500 dark:bg-signal-950/60 dark:text-signal-300' => $tag === $item->slug,
                                        ])
                                        aria-pressed="{{ $tag === $item->slug ? 'true' : 'false' }}"
                                    >
                                        #{{ $item->name }}
                                        <span class="tabular-nums opacity-75">{{ $item->posts_count }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Published authors --}}
                @if ($this->authors->isNotEmpty())
                    <div class="card-surface p-5" aria-labelledby="authors-heading">
                        <h3 id="authors-heading" class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                            {{ __('Active contributors') }}
                        </h3>

                        <ol class="mt-3 space-y-3">
                            @foreach ($this->authors as $index => $author)
                                <li class="flex items-center gap-3" wire:key="social-author-{{ $author->id }}">
                                    <span class="font-mono text-2xs tabular-nums text-ink-500 dark:text-ink-400">
                                        {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}
                                    </span>
                                    <span class="grid size-8 shrink-0 place-items-center rounded-full border border-ink-200 bg-ink-100 font-mono text-2xs font-semibold text-ink-700 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-200">
                                        {{ $author->initials() }}
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-xs font-semibold text-ink-900 dark:text-ink-50">
                                            {{ $author->name }}
                                        </p>
                                        <p class="font-mono text-2xs text-ink-500 dark:text-ink-400">
                                            {{ trans_choice(':count post|:count posts', (int) $author->published_posts_count, ['count' => (int) $author->published_posts_count]) }}
                                        </p>
                                    </div>
                                    <span class="font-mono text-2xs tabular-nums text-signal-700 dark:text-signal-400">
                                        {{ number_format((int) ($author->published_views_sum ?? 0)) }}
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                {{-- Honest participation card --}}
                <div class="card-surface p-5" aria-labelledby="participate-heading">
                    <h3 id="participate-heading" class="font-mono text-2xs font-semibold uppercase tracking-widest text-ink-500 dark:text-ink-400">
                        {{ __('Participate') }}
                    </h3>

                    @auth
                        <p class="mt-3 text-xs leading-relaxed text-ink-600 dark:text-ink-300">
                            {{ __('Draft new articles in the workspace or join the comment threads directly on any published post.') }}
                        </p>

                        <div class="mt-4 flex flex-wrap gap-2">
                            @if (auth()->user()?->hasPermission(AccountPermission::CreatePost))
                                <a
                                    href="{{ route('dashboard.posts.create') }}"
                                    wire:navigate
                                    class="focus-ring inline-flex min-h-9 items-center rounded-md bg-signal-600 px-3.5 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                                >
                                    {{ __('Write a post') }}
                                </a>
                            @endif

                            <a
                                href="{{ route('blog.index') }}"
                                wire:navigate
                                class="focus-ring inline-flex min-h-9 items-center rounded-md border border-ink-300 px-3.5 py-1.5 text-xs font-medium text-ink-800 transition-colors hover:border-ink-900 dark:border-ink-700 dark:text-ink-200 dark:hover:border-ink-400"
                            >
                                {{ __('Browse archive') }}
                            </a>
                        </div>
                    @else
                        <p class="mt-3 text-xs leading-relaxed text-ink-600 dark:text-ink-300">
                            {{ __('Sign in with a verified account to leave comments on articles or draft posts in your workspace.') }}
                        </p>

                        <div class="mt-4 flex flex-wrap gap-2">
                            <a
                                href="{{ route('login') }}"
                                wire:navigate
                                class="focus-ring inline-flex min-h-9 items-center rounded-md bg-signal-600 px-3.5 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-signal-700 dark:bg-signal-500 dark:text-ink-950 dark:hover:bg-signal-400"
                            >
                                {{ __('Sign in') }}
                            </a>

                            <a
                                href="{{ route('blog.index') }}"
                                wire:navigate
                                class="focus-ring inline-flex min-h-9 items-center rounded-md border border-ink-300 px-3.5 py-1.5 text-xs font-medium text-ink-800 transition-colors hover:border-ink-900 dark:border-ink-700 dark:text-ink-200 dark:hover:border-ink-400"
                            >
                                {{ __('Browse archive') }}
                            </a>
                        </div>
                    @endauth
                </div>
            </aside>
        </div>
    </section>
</div>
