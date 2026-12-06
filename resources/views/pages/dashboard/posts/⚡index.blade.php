<?php

use App\Actions\Posts\ArchivePost;
use App\Actions\Posts\DeletePost;
use App\Actions\Posts\PublishPost;
use App\Actions\Posts\UnpublishPost;
use App\Enums\AccountPermission;
use App\Enums\PostStatus;
use App\Models\Category;
use App\Models\Post;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Post management table with RBAC-enforced status actions, trash/restore,
 * and lean card-column queries.
 */
new #[Layout('layouts::app.dashboard')] #[Title('Posts')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $category = '';

    public function boot(): void
    {
        $this->authorize('viewAny', Post::class);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Posts',
            'description' => 'Manage your writing.',
            'noindex' => true,
        ]);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'category'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'category');
        $this->resetPage();
    }

    /**
     * Publish a draft, or republish an archived post.
     */
    public function publish(int $postId, PublishPost $publishPost): void
    {
        $post = $this->findManageablePost($postId);

        $this->authorize('publish', $post);

        if (! $publishPost->canPublish($post)) {
            Flux::toast(variant: 'danger', text: __('Add a title and body before publishing.'));

            return;
        }

        $publishPost->handle($post);

        unset($this->posts, $this->statusCounts, $this->trashedCount);

        Flux::toast(variant: 'success', text: __('Published.'));
    }

    /**
     * Move a published or archived post back to draft.
     */
    public function unpublish(int $postId, UnpublishPost $unpublishPost): void
    {
        $post = $this->findManageablePost($postId);

        $this->authorize('update', $post);

        if ($post->isPublished()) {
            $this->authorize('publish', $post);
        }

        $unpublishPost->handle($post);

        unset($this->posts, $this->statusCounts, $this->trashedCount);

        Flux::toast(variant: 'success', text: __('Moved to drafts.'));
    }

    /**
     * Retire a post without deleting it.
     */
    public function archive(int $postId, ArchivePost $archivePost): void
    {
        $post = $this->findManageablePost($postId);

        $this->authorize('update', $post);

        if ($post->isPublished()) {
            $this->authorize('publish', $post);
        }

        $archivePost->handle($post);

        unset($this->posts, $this->statusCounts, $this->trashedCount);

        Flux::toast(variant: 'success', text: __('Archived.'));
    }

    /**
     * Soft-delete a post (moves to Trash).
     */
    public function delete(int $postId, DeletePost $deletePost): void
    {
        $post = $this->findManageablePost($postId);

        $this->authorize('delete', $post);

        $deletePost->handle($post);

        Log::info('Post moved to trash.', [
            'actor_id' => auth()->id(),
            'post_id' => $post->id,
        ]);

        unset($this->posts, $this->statusCounts, $this->trashedCount);

        Flux::toast(variant: 'success', text: __('Post moved to trash.'));
    }

    /**
     * Restore a soft-deleted post from Trash.
     */
    public function restore(int $postId, DeletePost $deletePost): void
    {
        $post = $this->findManageablePost($postId, withTrashed: true);

        $this->authorize('restore', $post);

        $deletePost->restore($post);

        unset($this->posts, $this->statusCounts, $this->trashedCount);

        Flux::toast(variant: 'success', text: __('Post restored.'));
    }

    /**
     * Permanently delete a trashed post.
     */
    public function forceDelete(int $postId): void
    {
        $post = $this->findManageablePost($postId, withTrashed: true);

        $this->authorize('forceDelete', $post);

        $post->forceDelete();

        Log::info('Post permanently deleted.', [
            'actor_id' => auth()->id(),
            'post_id' => $postId,
        ]);

        unset($this->posts, $this->statusCounts, $this->trashedCount);

        Flux::toast(variant: 'success', text: __('Post permanently deleted.'));
    }

    protected function canManageAllPosts(): bool
    {
        return (bool) auth()->user()?->hasPermission(AccountPermission::UpdateAnyPost);
    }

    /**
     * Base query scoped to the signed-in author (or platform-wide for admins).
     *
     * @return Builder<Post>
     */
    protected function scopedPostsQuery(): Builder
    {
        return Post::query()->when(
            ! $this->canManageAllPosts(),
            fn (Builder $query) => $query->authoredBy(auth()->user()),
        );
    }

    protected function findManageablePost(int $postId, bool $withTrashed = false): Post
    {
        return $this->scopedPostsQuery()
            ->when($withTrashed, fn (Builder $query) => $query->withTrashed())
            ->findOrFail($postId);
    }

    /**
     * @return LengthAwarePaginator<int, Post>
     */
    #[Computed]
    public function posts(): LengthAwarePaginator
    {
        $isTrashView = $this->status === 'trashed';
        $validStatus = PostStatus::tryFrom($this->status);

        return $this->scopedPostsQuery()
            ->when($isTrashView, fn (Builder $query) => $query->onlyTrashed())
            ->cardColumns()
            ->with(['category:id,name,slug', 'user:id,name'])
            ->withCount('approvedComments as approved_comments_count')
            ->when($this->search !== '', fn (Builder $query) => $query->search($this->search))
            ->when(! $isTrashView && $validStatus !== null, fn (Builder $query) => $query->where('status', $validStatus))
            ->when($this->category !== '', fn (Builder $query) => $query->inCategory($this->category))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate((int) config('portfolio.blog.dashboard_per_page', 15))
            ->withQueryString();
    }

    /**
     * Status options for the filter, computed in a single GROUP BY query.
     *
     * @return array<string, array{label: string, count: int}>
     */
    #[Computed]
    public function statusCounts(): array
    {
        $grouped = $this->scopedPostsQuery()
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $counts = [];

        foreach (PostStatus::cases() as $case) {
            $counts[$case->value] = [
                'label' => $case->label(),
                'count' => (int) ($grouped[$case->value] ?? 0),
            ];
        }

        return $counts;
    }

    #[Computed]
    public function trashedCount(): int
    {
        return $this->scopedPostsQuery()->onlyTrashed()->count();
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->ordered()->get();
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->search !== '' || $this->status !== '' || $this->category !== '';
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Content"
        title="Posts"
        description="Every post in your workspace with its current state. Drafts and archived posts stay hidden from readers."
        :breadcrumbs="[['label' => __('Content')], ['label' => __('Posts')]]"
    >
        <x-slot:actions>
            <flux:button variant="primary" :href="route('dashboard.posts.create')" icon="plus" wire:navigate>
                {{ __('New post') }}
            </flux:button>
        </x-slot:actions>
    </x-app.ui.header>

    <x-app.ui.body max="full">
        {{-- Filters --}}
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="w-full lg:max-w-xs">
                <label for="post-search" class="sr-only">Search posts</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sui-muted" aria-hidden="true">
                        <flux:icon name="magnifying-glass" class="size-4" />
                    </span>

                    <input
                        id="post-search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search posts…"
                        autocomplete="off"
                        class="sui-control w-full pl-9"
                    />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1">
                <button
                    type="button"
                    wire:click="$set('status', '')"
                    @class(['sui-focus sui-tab', 'sui-tab-active' => $status === ''])
                >
                    All
                    <span class="opacity-70 tabular-nums">{{ array_sum(array_column($this->statusCounts, 'count')) }}</span>
                </button>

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

                @if ($this->trashedCount > 0 || $status === 'trashed')
                    <button
                        type="button"
                        wire:click="$set('status', 'trashed')"
                        @class(['sui-focus sui-tab', 'sui-tab-active' => $status === 'trashed'])
                    >
                        Trash
                        <span class="opacity-70 tabular-nums">{{ $this->trashedCount }}</span>
                    </button>
                @endif

                @if ($this->categories->isNotEmpty())
                    <span aria-hidden="true" class="mx-1 h-4 w-px bg-sui-hairline"></span>

                    <label for="category-filter" class="sr-only">Filter by category</label>
                    <select
                        id="category-filter"
                        wire:model.live="category"
                        class="sui-control w-auto !py-1.5 text-xs"
                    >
                        <option value="">All categories</option>
                        @foreach ($this->categories as $cat)
                            <option value="{{ $cat->slug }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                @endif

                @if ($this->hasFilters)
                    <button
                        type="button"
                        wire:click="clearFilters"
                        class="sui-focus sui-chip-neutral"
                    >
                        Clear
                    </button>
                @endif
            </div>
        </div>

        {{-- Table --}}
        <div class="sui-card mt-6 overflow-hidden">
            @if ($this->posts->isEmpty())
                <div class="sui-empty">
                    <div class="mx-auto grid size-11 place-items-center rounded-md border border-sui-hairline bg-sui-well text-sui-muted">
                        <flux:icon name="document-text" class="size-5" />
                    </div>

                    <p class="mt-4 text-base font-semibold tracking-tight text-sui-ink">
                        {{ $this->hasFilters ? 'No posts match those filters' : 'No posts yet' }}
                    </p>

                    <p class="mt-1.5 text-sm text-sui-muted">
                        {{ $this->hasFilters ? 'Try clearing the filters.' : 'Your writing will show up here once you start.' }}
                    </p>

                    <div class="mt-6">
                        @if ($this->hasFilters)
                            <flux:button variant="primary" wire:click="clearFilters" icon="arrow-path">
                                Reset filters
                            </flux:button>
                        @else
                            <flux:button variant="primary" :href="route('dashboard.posts.create')" icon="plus" wire:navigate>
                                Write your first post
                            </flux:button>
                        @endif
                    </div>
                </div>
            @else
                <div class="hidden border-b border-sui-hairline px-5 py-3 lg:grid lg:grid-cols-[1fr_120px_100px_100px_140px] lg:gap-4">
                    <span class="sui-table-head">Title</span>
                    <span class="sui-table-head">Status</span>
                    <span class="sui-table-head">Views</span>
                    <span class="sui-table-head">Comments</span>
                    <span class="sui-table-head text-right">Updated</span>
                </div>

                <ul class="divide-y divide-sui-hairline">
                    @foreach ($this->posts as $post)
                        <li
                            wire:key="dashboard-post-{{ $post->id }}"
                            class="sui-row group transition duration-150 ease-soft hover:bg-sui-hover"
                            x-data="{ confirmingDelete: false }"
                        >
                            <div class="flex flex-col gap-4 lg:grid lg:grid-cols-[1fr_120px_100px_100px_140px] lg:items-center">
                                <div class="min-w-0">
                                    @if ($post->trashed())
                                        <p class="block truncate text-sm font-medium text-sui-muted line-through">
                                            {{ $post->title }}
                                        </p>
                                    @else
                                        <a
                                            href="{{ route('dashboard.posts.edit', $post) }}"
                                            wire:navigate
                                            class="block truncate text-sm font-medium text-sui-ink transition duration-150 ease-soft hover:text-sui-accent-ink"
                                        >
                                            {{ $post->title }}
                                        </a>
                                    @endif

                                    <p class="mt-0.5 truncate text-2xs text-sui-muted">
                                        {{ $post->category?->name ?? 'Uncategorised' }}
                                        @if ($post->user_id !== auth()->id())
                                            · {{ $post->user->name }}
                                        @endif
                                        @if ($post->is_featured)
                                            · <span class="text-sui-attention-ink">featured</span>
                                        @endif
                                        @if ($post->trashed())
                                            · <span class="text-sui-danger">in trash</span>
                                        @endif
                                    </p>
                                </div>

                                <div class="flex items-center gap-2 lg:block">
                                    <span class="sui-table-head lg:hidden">Status</span>
                                    <flux:badge :color="$post->status->badgeColor()" size="sm">
                                        {{ $post->status->label() }}
                                    </flux:badge>
                                </div>

                                <div class="flex items-center justify-between gap-2 lg:block">
                                    <span class="sui-table-head lg:hidden">Views</span>
                                    <span class="sui-table-cell font-mono">
                                        {{ number_format($post->view_count) }}
                                    </span>
                                </div>

                                <div class="flex items-center justify-between gap-2 lg:block">
                                    <span class="sui-table-head lg:hidden">Comments</span>
                                    <span class="sui-table-cell font-mono">
                                        {{ $post->approved_comments_count }}
                                    </span>
                                </div>

                                <div class="flex items-center justify-between gap-2 lg:justify-end">
                                    @if ($post->updated_at)
                                        <time class="text-2xs text-sui-muted" datetime="{{ $post->updated_at->toIso8601String() }}">
                                            {{ $post->updated_at->diffForHumans(short: true) }}
                                        </time>
                                    @endif
                                </div>
                            </div>

                            {{-- Row actions --}}
                            <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-sui-hairline pt-3">
                                @if ($post->trashed())
                                    <flux:button variant="ghost" size="xs" wire:click="restore({{ $post->id }})" icon="arrow-uturn-left" wire:loading.attr="disabled">
                                        Restore
                                    </flux:button>

                                    <div class="ml-auto flex items-center gap-2">
                                        <template x-if="! confirmingDelete">
                                            <flux:button variant="ghost" size="xs" x-on:click="confirmingDelete = true" icon="trash" class="!text-sui-danger">
                                                Delete forever
                                            </flux:button>
                                        </template>
                                        <template x-if="confirmingDelete">
                                            <div class="flex items-center gap-2">
                                                <span class="text-2xs text-sui-danger">Delete permanently?</span>
                                                <flux:button variant="danger" size="xs" wire:click="forceDelete({{ $post->id }})" wire:loading.attr="disabled">
                                                    Confirm
                                                </flux:button>
                                                <flux:button variant="ghost" size="xs" x-on:click="confirmingDelete = false">
                                                    Cancel
                                                </flux:button>
                                            </div>
                                        </template>
                                    </div>
                                @else
                                    <flux:button variant="ghost" size="xs" :href="route('dashboard.posts.edit', $post)" icon="pencil-square" wire:navigate>
                                        Edit
                                    </flux:button>

                                    @if ($post->isPublished())
                                        <a
                                            href="{{ route('blog.show', $post) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="sui-action !px-2.5 !py-1.5 !text-xs"
                                        >
                                            <flux:icon name="arrow-top-right-on-square" class="size-3.5" />
                                            View
                                        </a>

                                        @can('publish', $post)
                                            <flux:button variant="ghost" size="xs" wire:click="unpublish({{ $post->id }})" icon="arrow-uturn-left" wire:loading.attr="disabled">
                                                Unpublish
                                            </flux:button>
                                        @endcan
                                    @else
                                        @can('publish', $post)
                                            <flux:button variant="ghost" size="xs" wire:click="publish({{ $post->id }})" icon="globe-alt" wire:loading.attr="disabled">
                                                Publish
                                            </flux:button>
                                        @endcan
                                    @endif

                                    @if ($post->status === PostStatus::Archived)
                                        <flux:button variant="ghost" size="xs" wire:click="unpublish({{ $post->id }})" icon="arrow-uturn-left" wire:loading.attr="disabled">
                                            Move to drafts
                                        </flux:button>
                                    @else
                                        <flux:button variant="ghost" size="xs" wire:click="archive({{ $post->id }})" icon="archive-box" wire:loading.attr="disabled">
                                            Archive
                                        </flux:button>
                                    @endif

                                    <div class="ml-auto flex items-center gap-2">
                                        <template x-if="! confirmingDelete">
                                            <flux:button variant="ghost" size="xs" x-on:click="confirmingDelete = true" icon="trash" class="!text-sui-danger">
                                                Trash
                                            </flux:button>
                                        </template>

                                        <template x-if="confirmingDelete">
                                            <div class="flex items-center gap-2">
                                                <span class="text-2xs text-sui-danger">Move to trash?</span>
                                                <flux:button variant="danger" size="xs" wire:click="delete({{ $post->id }})" wire:loading.attr="disabled">
                                                    Confirm
                                                </flux:button>
                                                <flux:button variant="ghost" size="xs" x-on:click="confirmingDelete = false">
                                                    Cancel
                                                </flux:button>
                                            </div>
                                        </template>
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <x-app.ui.pagination :paginator="$this->posts" label="Posts pagination" />
    </x-app.ui.body>
</div>
