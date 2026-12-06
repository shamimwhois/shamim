<?php

use App\Actions\Comments\ApproveComment;
use App\Actions\Comments\RejectComment;
use App\Enums\AccountPermission;
use App\Enums\CommentStatus;
use App\Models\Comment;
use App\Models\Post;
use App\Support\ContentCache;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Comment moderation queue.
 *
 * Accounts holding `comment:moderate` (Admins) moderate platform-wide comments
 * across every active post; regular authors moderate comments on their own posts.
 */
new #[Layout('layouts::app.dashboard')] #[Title('Comments')] class extends Component
{
    use WithPagination;

    #[Url(except: 'pending')]
    public string $status = 'pending';

    #[Url(except: '')]
    public string $post = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Comments',
            'description' => 'Moderate reader comments.',
            'noindex' => true,
        ]);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['status', 'post', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->status = 'pending';
        $this->post = '';
        $this->search = '';
        $this->resetPage();
    }

    public function approve(int $commentId, ApproveComment $approveComment): void
    {
        $comment = $this->findModeratableComment($commentId);

        $approveComment->handle($comment);

        $this->resetComputedCaches();

        Flux::toast(variant: 'success', text: __('Comment approved.'));
    }

    public function reject(int $commentId, RejectComment $rejectComment): void
    {
        $comment = $this->findModeratableComment($commentId);

        $rejectComment->handle($comment);

        $this->resetComputedCaches();

        Flux::toast(variant: 'success', text: __('Comment rejected.'));
    }

    /**
     * Atomically bulk-approve every pending comment on a post in one query.
     */
    public function approveAllOnPost(int $postId): void
    {
        $post = $this->scopedPostsQuery()->findOrFail($postId);

        $approvedCount = DB::transaction(function () use ($post): int {
            return $post->comments()
                ->pending()
                ->update([
                    'status' => CommentStatus::Approved->value,
                    'updated_at' => now(),
                ]);
        });

        if ($approvedCount > 0) {
            ContentCache::flush();
            Log::info('Bulk approved comments on post.', [
                'actor_id' => auth()->id(),
                'post_id' => $post->id,
                'count' => $approvedCount,
            ]);
        }

        $this->resetComputedCaches();

        Flux::toast(
            variant: 'success',
            text: trans_choice(':count comment approved.|:count comments approved.', $approvedCount, ['count' => $approvedCount]),
        );
    }

    public function delete(int $commentId): void
    {
        $comment = $this->findModeratableComment($commentId);
        $comment->delete();

        Log::info('Comment deleted by moderator.', [
            'actor_id' => auth()->id(),
            'comment_id' => $commentId,
        ]);

        $this->resetComputedCaches();

        Flux::toast(variant: 'success', text: __('Comment deleted.'));
    }

    protected function resetComputedCaches(): void
    {
        unset(
            $this->comments,
            $this->statusCounts,
            $this->posts,
            $this->pendingCount,
            $this->selectedPostPendingCount,
        );
    }

    #[Computed]
    public function canModeratePlatformWide(): bool
    {
        return (bool) auth()->user()?->hasPermission(AccountPermission::ModerateComments);
    }

    /**
     * @return Builder<Post>
     */
    protected function scopedPostsQuery(): Builder
    {
        return Post::query()->when(
            ! $this->canModeratePlatformWide,
            fn (Builder $query) => $query->authoredBy(auth()->user()),
        );
    }

    /**
     * @return Builder<Comment>
     */
    protected function scopedCommentsQuery(): Builder
    {
        return Comment::query()->whereHas('post', function (Builder $query): void {
            if (! $this->canModeratePlatformWide) {
                $query->authoredBy(auth()->user());
            }
        });
    }

    protected function findModeratableComment(int $commentId): Comment
    {
        return $this->scopedCommentsQuery()
            ->with('post:id,title,slug,user_id')
            ->findOrFail($commentId);
    }

    /**
     * @return LengthAwarePaginator<int, Comment>
     */
    #[Computed]
    public function comments(): LengthAwarePaginator
    {
        $validStatus = CommentStatus::tryFrom($this->status);

        return $this->scopedCommentsQuery()
            ->with(['post:id,title,slug', 'user:id,name,email', 'parent:id,body,user_id', 'parent.user:id,name'])
            ->withCount('replies')
            ->when($this->status !== 'all' && $validStatus !== null, fn (Builder $query) => $query->where('status', $validStatus))
            ->when($this->post !== '', fn (Builder $query) => $query->where('post_id', (int) $this->post))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(function (Builder $query): void {
                $term = trim($this->search);

                \App\Support\SqlLike::whereContains($query, ['body'], $term);
                $query->orWhereHas('user', fn (Builder $userQuery) => \App\Support\SqlLike::whereContains($userQuery, ['name'], $term));
            }))
            ->latest()
            ->paginate((int) config('portfolio.blog.comments_per_page', 20))
            ->withQueryString();
    }

    /**
     * Status tabs with counts, computed in one GROUP BY query.
     *
     * @return array<string, array{label: string, count: int}>
     */
    #[Computed]
    public function statusCounts(): array
    {
        $grouped = $this->scopedCommentsQuery()
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $total = 0;

        foreach ($grouped as $value) {
            $total += (int) $value;
        }

        $counts = [
            'all' => [
                'label' => 'All',
                'count' => $total,
            ],
        ];

        foreach (CommentStatus::cases() as $case) {
            $counts[$case->value] = [
                'label' => $case->label(),
                'count' => (int) ($grouped[$case->value] ?? 0),
            ];
        }

        return $counts;
    }

    /**
     * Posts that have comments, for the filter dropdown (lean columns only).
     *
     * @return Collection<int, Post>
     */
    #[Computed]
    public function posts(): Collection
    {
        return $this->scopedPostsQuery()
            ->select(['id', 'title'])
            ->whereHas('comments')
            ->withCount('comments')
            ->orderByDesc('comments_count')
            ->limit(100)
            ->get();
    }

    #[Computed]
    public function pendingCount(): int
    {
        return $this->statusCounts['pending']['count'] ?? 0;
    }

    #[Computed]
    public function selectedPostPendingCount(): int
    {
        if ($this->post === '') {
            return 0;
        }

        return $this->scopedCommentsQuery()
            ->where('post_id', (int) $this->post)
            ->pending()
            ->count();
    }

    #[Computed]
    public function hasActiveFilters(): bool
    {
        return $this->search !== '' || $this->post !== '' || $this->status !== 'pending';
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Engagement"
        title="Comments"
        description="Approve what adds to the conversation, reject what does not. Approved comments appear immediately on the post."
        :breadcrumbs="[['label' => __('Engagement')], ['label' => __('Comments')]]"
    >
        <x-slot:actions>
            @if ($this->pendingCount > 0 && $status === 'pending')
                <span class="sui-chip-warning !px-3 !py-2">
                    <span class="size-1.5 rounded-full bg-sui-warning" aria-hidden="true"></span>
                    {{ trans_choice(':count waiting|:count waiting', $this->pendingCount, ['count' => $this->pendingCount]) }}
                </span>
            @endif
        </x-slot:actions>
    </x-app.ui.header>

    <x-app.ui.body>
        {{-- Filters --}}
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="w-full lg:max-w-xs">
                <label for="comment-search" class="sr-only">Search comments</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sui-muted" aria-hidden="true">
                        <flux:icon name="magnifying-glass" class="size-4" />
                    </span>

                    <input
                        id="comment-search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search by comment or author…"
                        autocomplete="off"
                        class="sui-control w-full pl-9"
                    />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1">
                @foreach ($this->statusCounts as $value => $meta)
                    <button
                        type="button"
                        wire:click="$set('status', '{{ $value }}')"
                        @class(['sui-focus sui-tab', 'sui-tab-active' => $status === $value])
                    >
                        {{ $meta['label'] }}
                        <span class="opacity-70 tabular-nums">{{ $meta['count'] }}</span>
                    </button>
                @endforeach

                @if ($this->posts->isNotEmpty())
                    <span aria-hidden="true" class="mx-1 h-4 w-px bg-sui-hairline"></span>

                    <label for="post-filter" class="sr-only">Filter by post</label>
                    <select
                        id="post-filter"
                        wire:model.live="post"
                        class="sui-control w-auto max-w-[200px] !py-1.5 text-xs"
                    >
                        <option value="">All posts</option>
                        @foreach ($this->posts as $p)
                            <option value="{{ $p->id }}">{{ Str::limit($p->title, 32) }} ({{ $p->comments_count }})</option>
                        @endforeach
                    </select>
                @endif

                @if ($this->hasActiveFilters)
                    <button type="button" wire:click="clearFilters" class="sui-focus sui-chip-neutral">
                        Clear
                    </button>
                @endif
            </div>
        </div>

        {{-- Per-post bulk approval banner --}}
        @if ($post !== '' && $this->selectedPostPendingCount > 0 && $status === 'pending')
            <div class="sui-card mt-4 flex flex-wrap items-center gap-3 px-4 py-3">
                <p class="text-xs leading-normal text-sui-muted">
                    {{ trans_choice(':count pending comment|:count pending comments', $this->selectedPostPendingCount, ['count' => $this->selectedPostPendingCount]) }} on this post.
                </p>
                <flux:button
                    class="ml-auto"
                    size="xs"
                    variant="primary"
                    wire:click="approveAllOnPost({{ (int) $post }})"
                    wire:loading.attr="disabled"
                    icon="check-badge"
                >
                    Approve all
                </flux:button>
            </div>
        @endif

        {{-- Comment list --}}
        <div class="mt-6 space-y-3">
            @if ($this->comments->isEmpty())
                <div class="sui-card sui-empty">
                    <div class="mx-auto grid size-11 place-items-center rounded-md border border-sui-hairline bg-sui-well text-sui-muted">
                        <flux:icon name="check-badge" class="size-5" />
                    </div>

                    <p class="mt-4 text-base font-semibold tracking-tight text-sui-ink">
                        @if ($status === 'pending' && $search === '' && $post === '')
                            Nothing waiting for review
                        @else
                            No comments match those filters
                        @endif
                    </p>

                    <p class="mt-1.5 text-sm text-sui-muted">
                        @if ($status === 'pending' && $search === '' && $post === '')
                            New comments will appear here for review.
                        @else
                            Try a different status or clear the active filters.
                        @endif
                    </p>

                    @if ($this->hasActiveFilters)
                        <div class="mt-5">
                            <flux:button size="sm" variant="primary" wire:click="clearFilters">
                                Reset filters
                            </flux:button>
                        </div>
                    @endif
                </div>
            @else
                @foreach ($this->comments as $comment)
                    <article
                        wire:key="comment-{{ $comment->id }}"
                        @class([
                            'sui-card p-5 transition duration-200 ease-soft',
                            '!border-sui-attention-border dark:!border-sui-attention-border/40' => $comment->status === CommentStatus::Pending,
                        ])
                    >
                        <div class="flex gap-4">
                            <div aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-md border border-sui-hairline bg-sui-well text-xs font-semibold text-sui-muted">
                                {{ Str::of($comment->user->name)->substr(0, 1)->upper() }}
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <p class="text-sm font-semibold tracking-tight text-sui-ink">
                                        {{ $comment->user->name }}
                                    </p>

                                    @if ($this->canModeratePlatformWide)
                                        <span class="text-2xs text-sui-muted">
                                            {{ $comment->user->email }}
                                        </span>
                                    @endif

                                    @if ($comment->created_at)
                                        <time class="text-2xs text-sui-muted" datetime="{{ $comment->created_at->toIso8601String() }}">
                                            {{ $comment->created_at->diffForHumans() }}
                                        </time>
                                    @endif

                                    <flux:badge :color="$comment->status->badgeColor()" size="sm">
                                        {{ $comment->status->label() }}
                                    </flux:badge>

                                    @if ($comment->parent_id !== null)
                                        <span class="text-2xs text-sui-muted">
                                            reply to {{ $comment->parent?->user?->name ?? 'a previous comment' }}
                                        </span>
                                    @endif
                                </div>

                                <p class="mt-1.5 text-2xs text-sui-muted">
                                    on
                                    <a
                                        href="{{ route('blog.show', $comment->post) }}#comments-heading"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="sui-link"
                                    >
                                        {{ $comment->post->title }}
                                    </a>
                                </p>

                                @if ($comment->parent)
                                    <blockquote class="mt-3 border-l-2 border-sui-hairline pl-3 text-xs leading-normal text-sui-muted">
                                        {{ Str::limit($comment->parent->body, 140) }}
                                    </blockquote>
                                @endif

                                <div class="mt-3 text-sm leading-normal text-sui-body">
                                    {!! nl2br(e($comment->body)) !!}
                                </div>

                                <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-sui-hairline pt-3">
                                    @if ($comment->status !== CommentStatus::Approved)
                                        <flux:button
                                            size="xs"
                                            variant="primary"
                                            wire:click="approve({{ $comment->id }})"
                                            wire:loading.attr="disabled"
                                            icon="check"
                                        >
                                            Approve
                                        </flux:button>
                                    @endif

                                    @if ($comment->status !== CommentStatus::Rejected)
                                        <flux:button
                                            size="xs"
                                            variant="ghost"
                                            wire:click="reject({{ $comment->id }})"
                                            wire:loading.attr="disabled"
                                            icon="x-mark"
                                        >
                                            Reject
                                        </flux:button>
                                    @endif

                                    <a
                                        href="{{ route('blog.show', $comment->post) }}#comments-heading"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="sui-action !px-2.5 !py-1.5 !text-xs"
                                    >
                                        <flux:icon name="arrow-top-right-on-square" class="size-3.5" />
                                        View in context
                                    </a>

                                    <div class="ml-auto" x-data="{ confirming: false }">
                                        <template x-if="! confirming">
                                            <flux:button
                                                size="xs"
                                                variant="ghost"
                                                x-on:click="confirming = true"
                                                icon="trash"
                                                class="!text-sui-danger"
                                            >
                                                Delete
                                            </flux:button>
                                        </template>

                                        <template x-if="confirming">
                                            <div class="flex items-center gap-2">
                                                <span class="text-2xs text-sui-danger">
                                                    {{ $comment->replies_count > 0 ? __('Deletes :n replies too. Sure?', ['n' => $comment->replies_count]) : __('Sure?') }}
                                                </span>
                                                <flux:button size="xs" variant="danger" wire:click="delete({{ $comment->id }})" wire:loading.attr="disabled">
                                                    Delete
                                                </flux:button>
                                                <flux:button size="xs" variant="ghost" x-on:click="confirming = false">
                                                    No
                                                </flux:button>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>
                @endforeach
            @endif
        </div>

        <x-app.ui.pagination :paginator="$this->comments" label="Comments pagination" class="mt-6" />
    </x-app.ui.body>
</div>
