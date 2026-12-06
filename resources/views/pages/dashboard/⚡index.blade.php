<?php

use App\Data\PostMetrics;
use App\Enums\AccountRole;
use App\Enums\CommentStatus;
use App\Models\Comment;
use App\Models\Post;
use App\Support\Seo;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Dashboard overview — the author workspace.
 */
new #[Layout('layouts::app.dashboard')] #[Title('Dashboard')] class extends Component
{
    public function mount(): void
    {
        $role = auth()->user()->accountRole();

        if ($role !== AccountRole::User) {
            $routeName = $role->dashboardRoute();

            if (app('router')->has($routeName)) {
                $this->redirectRoute($routeName, navigate: true);

                return;
            }
        }

        app(Seo::class)->set([
            'title' => 'Dashboard',
            'description' => 'Author dashboard for '.config('portfolio.author.name'),
            'noindex' => true,
        ]);
    }

    #[Computed]
    public function metrics(): PostMetrics
    {
        return PostMetrics::forAuthor(auth()->user());
    }

    /**
     * Most recent comments awaiting moderation on THIS author's active posts.
     *
     * Scoped via `whereHas('post', ...)` so neither other authors' pending
     * comments nor orphaned comments on soft-deleted posts can leak or 500.
     *
     * @return Collection<int, Comment>
     */
    #[Computed]
    public function pendingComments(): Collection
    {
        return Comment::query()
            ->pending()
            ->whereHas('post', fn ($query) => $query->authoredBy(auth()->user()))
            ->with(['post:id,title,slug', 'user:id,name'])
            ->latest()
            ->limit(5)
            ->get();
    }

    /**
     * Recently edited posts, drafts first.
     *
     * @return Collection<int, Post>
     */
    #[Computed]
    public function recentPosts(): Collection
    {
        return Post::query()
            ->authoredBy(auth()->user())
            ->cardColumns()
            ->with('category:id,name,slug')
            ->withCount(['comments' => fn ($query) => $query->approved()])
            ->orderByRaw("case when status = 'draft' then 0 else 1 end")
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get();
    }

    /**
     * Posts with a pending comment, so the queue can be scanned by post.
     *
     * @return Collection<int, Post>
     */
    #[Computed]
    public function postsNeedingModeration(): Collection
    {
        return Post::query()
            ->authoredBy(auth()->user())
            ->cardColumns()
            ->whereHas('comments', fn ($query) => $query->where('status', CommentStatus::Pending))
            ->withCount(['comments as pending_count' => fn ($query) => $query->where('status', CommentStatus::Pending)])
            ->orderByDesc('pending_count')
            ->limit(5)
            ->get();
    }

    /**
     * The most-read published posts.
     *
     * @return Collection<int, Post>
     */
    #[Computed]
    public function topPosts(): Collection
    {
        return Post::query()
            ->authoredBy(auth()->user())
            ->published()
            ->cardColumns()
            ->orderByDesc('view_count')
            ->limit(5)
            ->get();
    }

    /**
     * Publishing activity: posts published per week for the last 12 weeks,
     * fetched in a single range query rather than 12 COUNT queries.
     *
     * @return array{series: array<int, int>, labels: array<int, string>}
     */
    #[Computed]
    public function publishActivity(): array
    {
        $start = now()->startOfWeek()->subWeeks(11);
        $end = now()->endOfWeek();

        $timestamps = Post::query()
            ->authoredBy(auth()->user())
            ->published()
            ->whereBetween('published_at', [$start, $end])
            ->pluck('published_at');

        $buckets = array_fill(0, 12, 0);
        $labels = [];

        for ($week = 0; $week < 12; $week++) {
            $labels[$week] = $start->copy()->addWeeks($week)->format('M j');
        }

        foreach ($timestamps as $publishedAt) {
            if ($publishedAt === null) {
                continue;
            }

            $weekIndex = (int) $start->diffInWeeks($publishedAt->startOfWeek());

            if ($weekIndex >= 0 && $weekIndex < 12) {
                $buckets[$weekIndex]++;
            }
        }

        return ['series' => $buckets, 'labels' => $labels];
    }

    /**
     * Actionable tasks derived from real database queues.
     *
     * @return array<int, array{label: string, meta: string, href: string, icon: string, tone: string}>
     */
    #[Computed]
    public function tasks(): array
    {
        $tasks = [];

        $pending = $this->metrics->pendingComments;

        if ($pending > 0) {
            $tasks[] = [
                'label' => trans_choice('Review :count waiting comment|Review :count waiting comments', $pending, ['count' => $pending]),
                'meta' => __('Readers are waiting on a reply'),
                'href' => route('dashboard.comments'),
                'icon' => 'shield-exclamation',
                'tone' => 'attention',
            ];
        }

        $drafts = $this->metrics->draftPosts;

        if ($drafts > 0) {
            $tasks[] = [
                'label' => trans_choice('Finish :count draft post|Finish :count draft posts', $drafts, ['count' => $drafts]),
                'meta' => __('Work in progress, invisible to readers'),
                'href' => route('dashboard.posts.index', ['status' => 'draft']),
                'icon' => 'pencil-square',
                'tone' => 'primary',
            ];
        }

        if ($pending === 0 && $drafts === 0 && $this->metrics->publishedPosts === 0) {
            $tasks[] = [
                'label' => __('Write your first post'),
                'meta' => __('Start a draft in the editor'),
                'href' => route('dashboard.posts.create'),
                'icon' => 'document-text',
                'tone' => 'info',
            ];
        }

        return $tasks;
    }
}; ?>

<div>
    <x-app.ui.body>
        <x-app.ui.welcome-card
            :level="1"
            eyebrow="Overview"
            :title="'Welcome back, '.Str::of(auth()->user()->name)->explode(' ')->first()"
            description="A snapshot of your writing: what is published, what is waiting, and what is getting read."
            icon="document-text"
        >
            <x-slot:actions>
                <a
                    href="{{ route('dashboard.posts.create') }}"
                    wire:navigate
                    class="sui-focus inline-flex items-center gap-2 rounded-md bg-white px-4 py-2 text-sm font-semibold text-slate-900 shadow-soft-2 transition duration-150 ease-soft hover:-translate-y-px"
                >
                    <flux:icon name="plus" class="size-4" />
                    {{ __('New post') }}
                </a>
            </x-slot:actions>
        </x-app.ui.welcome-card>

        <section aria-labelledby="metrics-heading">
            <h2 id="metrics-heading" class="sr-only">{{ __('Content metrics') }}</h2>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <x-app.ui.stat
                    label="Published"
                    :value="$this->metrics->publishedPosts"
                    icon="globe-alt"
                    tone="success"
                    hint="Live on the public site"
                    :href="route('dashboard.posts.index', ['status' => 'published'])"
                />

                <x-app.ui.stat
                    label="Drafts"
                    :value="$this->metrics->draftPosts"
                    icon="pencil-square"
                    tone="secondary"
                    hint="Work in progress"
                    :href="route('dashboard.posts.index', ['status' => 'draft'])"
                />

                <x-app.ui.stat
                    label="Awaiting moderation"
                    :value="$this->metrics->pendingComments"
                    icon="shield-exclamation"
                    :tone="$this->metrics->pendingComments > 0 ? 'attention' : 'primary'"
                    :hint="$this->metrics->pendingComments > 0 ? 'Needs your review' : 'Queue is clear'"
                    :href="route('dashboard.comments')"
                />

                <x-app.ui.stat
                    label="Total views"
                    :value="$this->metrics->totalViews"
                    icon="eye"
                    tone="info"
                    hint="Across all posts"
                />

                <x-app.ui.stat
                    label="Comments"
                    :value="$this->metrics->totalComments"
                    icon="chat-bubble-left-right"
                    tone="primary"
                    hint="All statuses"
                    :href="route('dashboard.comments')"
                />

                <x-app.ui.stat
                    label="Archived"
                    :value="$this->metrics->archivedPosts"
                    icon="archive-box"
                    tone="danger"
                    hint="Retired but retained"
                    :href="route('dashboard.posts.index', ['status' => 'archived'])"
                />
            </div>
        </section>

        @php
            $activity = $this->publishActivity;
        @endphp

        <div class="grid gap-6 xl:grid-cols-2">
            <x-app.ui.chart-card
                :title="__('Publishing activity')"
                :description="__('Posts published per week over the last twelve weeks.')"
                :series="$activity['series']"
                :labels="$activity['labels']"
                :empty="__('Nothing published in the last twelve weeks yet.')"
            />

            <x-app.ui.task-list
                :title="__('Up next')"
                :description="__('Open items across your posts and comment queue.')"
                :tasks="$this->tasks"
            />
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <x-app.ui.section
                :title="__('Moderation queue')"
                heading-id="queue-heading"
                icon="shield-exclamation"
                :tone="$this->metrics->pendingComments > 0 ? 'attention' : 'default'"
                :padded="false"
                aria-labelledby="queue-heading"
            >
                <x-slot:actions>
                    @if ($this->metrics->pendingComments > 0)
                        <span class="sui-chip-warning">
                            {{ $this->metrics->pendingComments }}
                        </span>
                    @endif
                </x-slot:actions>

                @if ($this->pendingComments->isEmpty())
                    <div class="sui-empty">
                        <div class="mx-auto grid size-10 place-items-center rounded-full border border-emerald-500/30 bg-sui-success-soft text-sui-success">
                            <flux:icon name="check" class="size-5" />
                        </div>
                        <p class="mt-3 text-sm font-medium text-sui-ink">{{ __('The queue is clear.') }}</p>
                        <p class="mt-1 text-xs leading-normal text-sui-muted">{{ __('Nothing is waiting for your review.') }}</p>
                    </div>
                @else
                    <ul class="divide-y divide-sui-hairline">
                        @foreach ($this->pendingComments as $comment)
                            <li class="sui-row-lg">
                                <div class="flex items-start gap-3">
                                    <div aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-md border border-sui-hairline bg-sui-well text-2xs font-semibold text-sui-muted">
                                        {{ Str::of($comment->user->name)->substr(0, 1)->upper() }}
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <p class="text-xs font-medium text-sui-ink">
                                            {{ $comment->user->name }}
                                            <span class="font-normal text-sui-muted">{{ __('on') }}</span>
                                            {{ Str::limit($comment->post->title, 42) }}
                                        </p>
                                        <p class="mt-1.5 line-clamp-2 text-sm leading-normal text-sui-body">
                                            {{ $comment->body }}
                                        </p>
                                        <p class="mt-2 text-2xs text-sui-muted">
                                            {{ $comment->created_at?->diffForHumans() }}
                                        </p>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="border-t border-sui-hairline px-5 py-3">
                        <a
                            href="{{ route('dashboard.comments') }}"
                            wire:navigate
                            class="sui-link text-xs"
                        >
                            {{ __('Review all') }} &rarr;
                        </a>
                    </div>
                @endif
            </x-app.ui.section>

            <x-app.ui.section
                :title="__('Recently edited')"
                heading-id="recent-heading"
                icon="pencil-square"
                :padded="false"
                aria-labelledby="recent-heading"
            >
                <x-slot:actions>
                    <a
                        href="{{ route('dashboard.posts.index') }}"
                        wire:navigate
                        class="sui-link text-xs"
                    >
                        {{ __('All posts') }} &rarr;
                    </a>
                </x-slot:actions>

                @if ($this->recentPosts->isEmpty())
                    <div class="sui-empty">
                        <div class="mx-auto grid size-10 place-items-center rounded-md border border-sui-hairline bg-sui-well text-sui-muted">
                            <flux:icon name="document-text" class="size-5" />
                        </div>
                        <p class="mt-3 text-sm font-medium text-sui-ink">{{ __('No posts yet.') }}</p>
                        <flux:button class="mt-4" variant="primary" size="sm" :href="route('dashboard.posts.create')" icon="plus" wire:navigate>
                            {{ __('Write the first one') }}
                        </flux:button>
                    </div>
                @else
                    <ul class="divide-y divide-sui-hairline">
                        @foreach ($this->recentPosts as $post)
                            <li>
                                <a
                                    href="{{ route('dashboard.posts.edit', $post) }}"
                                    wire:navigate
                                    class="sui-row-lg flex items-center gap-4 transition duration-150 ease-soft hover:bg-sui-hover"
                                >
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium text-sui-ink">
                                            {{ $post->title }}
                                        </p>
                                        <p class="mt-0.5 text-2xs text-sui-muted">
                                            {{ $post->category?->name ?? 'Uncategorised' }}
                                            &middot; {{ __('updated') }} {{ $post->updated_at?->diffForHumans() }}
                                        </p>
                                    </div>

                                    <flux:badge :color="$post->status->badgeColor()" size="sm" class="shrink-0">
                                        {{ $post->status->label() }}
                                    </flux:badge>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-app.ui.section>
        </div>

        @if ($this->topPosts->isNotEmpty())
            <x-app.ui.section :title="__('Most read')" heading-id="top-heading" icon="eye" :padded="false" aria-labelledby="top-heading">
                <ol class="divide-y divide-sui-hairline">
                    @foreach ($this->topPosts as $index => $post)
                        <li class="sui-row-lg flex items-center gap-4">
                            <span class="w-6 shrink-0 font-mono text-2xs tabular-nums text-sui-muted">
                                {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}
                            </span>

                            <a
                                href="{{ route('blog.show', $post) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="min-w-0 flex-1 truncate text-sm text-sui-ink transition duration-150 ease-soft hover:text-sui-accent-ink"
                            >
                                {{ $post->title }}
                            </a>

                            <span class="shrink-0 font-mono text-2xs tabular-nums text-sui-muted">
                                {{ number_format($post->view_count) }}
                            </span>
                        </li>
                    @endforeach
                </ol>
            </x-app.ui.section>
        @endif

        @if ($this->postsNeedingModeration->isNotEmpty())
            <x-app.ui.section
                :title="__('Posts with comments waiting')"
                heading-id="by-post-heading"
                icon="chat-bubble-left-right"
                tone="attention"
                aria-labelledby="by-post-heading"
            >
                <ul class="space-y-2">
                    @foreach ($this->postsNeedingModeration as $post)
                        <li class="sui-row !py-2 flex items-center justify-between gap-4">
                            <a
                                href="{{ route('dashboard.comments', ['post' => $post->id]) }}"
                                wire:navigate
                                class="min-w-0 truncate text-sm text-sui-ink transition duration-150 ease-soft hover:text-sui-accent-ink"
                            >
                                {{ $post->title }}
                            </a>
                            <span class="sui-chip-warning">
                                {{ $post->pending_count }} {{ __('waiting') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </x-app.ui.section>
        @endif
    </x-app.ui.body>
</div>
