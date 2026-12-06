<?php

use App\Actions\Posts\CreatePost;
use App\Actions\Posts\DeletePost;
use App\Actions\Posts\SyncPostTags;
use App\Actions\Posts\UpdatePost;
use App\Enums\AccountPermission;
use App\Enums\PostStatus;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Rules\PostSlug;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The post editor (create + edit) with strict RBAC enforcement, safe autosave,
 * and full Archived/Draft/Published lifecycle support.
 */
new #[Layout('layouts::app.dashboard')] #[Title('Editor')] class extends Component
{
    #[Locked]
    public ?Post $post = null;

    public string $title = '';

    public string $slug = '';

    #[Locked]
    public bool $slugCustomized = false;

    public string $excerpt = '';

    public string $body = '';

    public ?int $categoryId = null;

    /**
     * Tag IDs currently attached.
     *
     * @var array<int, int>
     */
    public array $tagIds = [];

    public bool $isFeatured = false;

    public string $intendedStatus = PostStatus::Draft->value;

    #[Locked]
    public string $savedStatus = PostStatus::Draft->value;

    public string $tagInput = '';

    #[Locked]
    public ?string $lastSavedAt = null;

    #[Locked]
    public bool $dirty = false;

    public function mount(?Post $post = null): void
    {
        app(Seo::class)->set([
            'title' => $post?->exists ? 'Edit: '.$post->title : 'New post',
            'noindex' => true,
        ]);

        if ($post?->exists) {
            abort_unless(auth()->user()->can('update', $post), 404);

            $this->post = $post->load('tags');
            $this->title = $post->title;
            $this->slug = $post->slug;
            $this->slugCustomized = true;
            $this->excerpt = $post->excerpt ?? '';
            $this->body = $post->body;
            $this->categoryId = $post->category_id;
            $this->tagIds = $post->tags->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
            $this->isFeatured = $post->is_featured;
            $this->intendedStatus = $post->status->value;
            $this->savedStatus = $post->status->value;
            $this->lastSavedAt = $post->updated_at?->toIso8601String();
        } else {
            $this->authorize('create', Post::class);
        }
    }

    public function updated(string $property): void
    {
        if ($property === 'slug') {
            $this->slugCustomized = trim($this->slug) !== '';
        }

        if (in_array($property, ['title', 'slug', 'excerpt', 'body', 'categoryId', 'tagIds', 'isFeatured'], true)) {
            $this->dirty = true;
        }
    }

    /**
     * Best-effort autosave for existing posts.
     *
     * Never changes post status so a draft is never accidentally published by
     * an autosave, and enforces update authorization on every invocation.
     */
    public function autosave(UpdatePost $updatePost, SyncPostTags $syncPostTags): void
    {
        if ($this->post === null || ! $this->post->exists || ! $this->dirty) {
            return;
        }

        $this->authorize('update', $this->post);

        try {
            $this->validate([
                'title' => ['required', 'string', 'max:255'],
                'slug' => ['required', 'string', 'max:255', new PostSlug($this->post->id)],
                'excerpt' => ['nullable', 'string', 'max:500'],
                'body' => ['required', 'string', 'max:100000'],
                'categoryId' => ['nullable', 'integer', 'exists:categories,id'],
                'tagIds' => ['array', 'max:20'],
                'tagIds.*' => ['integer', 'exists:tags,id'],
            ]);
        } catch (ValidationException) {
            return;
        }

        $this->persist($updatePost, $syncPostTags, applyStatusTransition: false);

        $this->lastSavedAt = now()->toIso8601String();
        $this->dirty = false;
    }

    /**
     * Explicit save. Validates, enforces publish/feature permissions, and persists.
     */
    public function save(CreatePost $createPost, UpdatePost $updatePost, SyncPostTags $syncPostTags): void
    {
        $user = auth()->user();

        if ($this->post !== null && $this->post->exists) {
            $this->authorize('update', $this->post);
        } else {
            $this->authorize('create', Post::class);
        }

        if (trim($this->slug) === '' && trim($this->title) !== '') {
            $this->slug = Post::generateUniqueSlug($this->title, $this->post?->id);
        }

        $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', new PostSlug($this->post?->id)],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:100000'],
            'categoryId' => ['nullable', 'integer', 'exists:categories,id'],
            'intendedStatus' => ['required', Rule::enum(PostStatus::class)],
            'tagIds' => ['array', 'max:20'],
            'tagIds.*' => ['integer', 'exists:tags,id'],
        ]);

        $targetStatus = PostStatus::from($this->intendedStatus);

        if ($targetStatus === PostStatus::Published && ! $this->canPublish) {
            abort(403, __('Your account does not have permission to publish posts.'));
        }

        if ($this->post !== null && $this->post->exists) {
            if ($this->post->isPublished() && $targetStatus !== PostStatus::Published && ! $this->canPublish) {
                abort(403);
            }

            $this->persist($updatePost, $syncPostTags, applyStatusTransition: true);
            $this->lastSavedAt = now()->toIso8601String();
            $this->dirty = false;

            Flux::toast(variant: 'success', text: __('Post saved.'));

            return;
        }

        $resolvedTags = $this->resolvedTagIds($syncPostTags);

        $this->post = $createPost->handle(
            $user,
            [
                'title' => $this->title,
                'slug' => $this->slug,
                'excerpt' => $this->excerpt,
                'body' => $this->body,
                'category_id' => $this->categoryId,
                'status' => $targetStatus,
                'is_featured' => $this->canFeature ? $this->isFeatured : false,
            ],
            $resolvedTags,
        );

        $this->tagIds = $resolvedTags;
        $this->tagInput = '';
        $this->slugCustomized = true;
        $this->savedStatus = $this->post->status->value;
        $this->intendedStatus = $this->post->status->value;
        $this->isFeatured = $this->post->is_featured;
        $this->lastSavedAt = now()->toIso8601String();
        $this->dirty = false;

        Flux::toast(variant: 'success', text: __('Post created.'));

        $this->redirectRoute('dashboard.posts.edit', $this->post, navigate: true);
    }

    /**
     * Write the current form state to an existing post.
     */
    protected function persist(UpdatePost $updatePost, SyncPostTags $syncPostTags, bool $applyStatusTransition): void
    {
        if ($this->post === null) {
            return;
        }

        $resolvedTags = $this->resolvedTagIds($syncPostTags);

        $payload = [
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'body' => $this->body,
            'category_id' => $this->categoryId,
        ];

        if ($this->canFeature) {
            $payload['is_featured'] = $this->isFeatured;
        }

        if ($applyStatusTransition) {
            $payload['status'] = PostStatus::from($this->intendedStatus);
        }

        $this->post = $updatePost->handle($this->post, $payload, $resolvedTags);

        $this->tagIds = $resolvedTags;
        $this->tagInput = '';
        $this->savedStatus = $this->post->status->value;
        $this->isFeatured = $this->post->is_featured;

        unset($this->selectedTags, $this->tagSuggestions);
    }

    /**
     * Resolve tag IDs to attach; only accounts holding ManageTaxonomy may mint
     * new global tags from free text.
     *
     * @return array<int, int>
     */
    protected function resolvedTagIds(SyncPostTags $syncPostTags): array
    {
        $ids = array_values(array_unique(array_map('intval', $this->tagIds)));

        $typed = collect(explode(',', $this->tagInput))
            ->map(fn (string $name): string => trim($name))
            ->filter(fn (string $name): bool => $name !== '')
            ->take(20)
            ->values();

        if ($typed->isNotEmpty()) {
            $typedIds = $this->canManageTaxonomy
                ? $syncPostTags->resolveIds($typed)
                : $syncPostTags->existingIds($typed)->all();

            $ids = array_merge($ids, $typedIds);
        }

        return array_slice(array_values(array_unique($ids)), 0, 20);
    }

    /**
     * Add one or more comma-separated tags from the inline input.
     */
    public function addTag(SyncPostTags $syncPostTags): void
    {
        $typed = collect(explode(',', $this->tagInput))
            ->map(fn (string $name): string => trim($name))
            ->filter(fn (string $name): bool => $name !== '')
            ->take(20)
            ->values();

        if ($typed->isEmpty()) {
            return;
        }

        $ids = $this->canManageTaxonomy
            ? $syncPostTags->resolveIds($typed)
            : $syncPostTags->existingIds($typed)->all();

        if ($ids === [] && ! $this->canManageTaxonomy) {
            Flux::toast(variant: 'warning', text: __('Only existing tags can be attached by your role.'));

            return;
        }

        $this->tagIds = array_slice(array_values(array_unique(array_merge($this->tagIds, $ids))), 0, 20);
        $this->tagInput = '';
        $this->dirty = true;

        unset($this->selectedTags, $this->tagSuggestions);
    }

    public function removeTag(int $tagId): void
    {
        $this->tagIds = array_values(array_filter($this->tagIds, fn (int $id): bool => $id !== $tagId));
        $this->dirty = true;

        unset($this->selectedTags, $this->tagSuggestions);
    }

    public function addSuggestedTag(int $tagId): void
    {
        if (in_array($tagId, $this->tagIds, true) || count($this->tagIds) >= 20) {
            return;
        }

        if (! Tag::query()->whereKey($tagId)->exists()) {
            return;
        }

        $this->tagIds = array_values(array_unique(array_merge($this->tagIds, [$tagId])));
        $this->dirty = true;

        unset($this->selectedTags, $this->tagSuggestions);
    }

    public function setStatus(string $status): void
    {
        $resolved = PostStatus::tryFrom($status);

        if ($resolved === null) {
            return;
        }

        if ($resolved === PostStatus::Published && ! $this->canPublish) {
            Flux::toast(variant: 'danger', text: __('Your account role can save drafts only.'));

            return;
        }

        $this->intendedStatus = $resolved->value;
        $this->dirty = true;
    }

    /**
     * Derive a slug from the title whenever the author has not manually
     * customized the slug field.
     */
    public function syncSlugFromTitle(): void
    {
        if (! $this->slugCustomized || trim($this->slug) === '') {
            $this->slug = Str::slug($this->title);
        }
    }

    public function delete(DeletePost $deletePost): void
    {
        if ($this->post === null) {
            return;
        }

        $this->authorize('delete', $this->post);

        $deletePost->handle($this->post);

        Flux::toast(variant: 'success', text: __('Post moved to trash.'));

        $this->redirectRoute('dashboard.posts.index', navigate: true);
    }

    #[Computed]
    public function canPublish(): bool
    {
        return (bool) auth()->user()?->hasPermission(AccountPermission::PublishPost);
    }

    #[Computed]
    public function canFeature(): bool
    {
        return (bool) auth()->user()?->can('feature', Post::class);
    }

    #[Computed]
    public function canManageTaxonomy(): bool
    {
        return (bool) auth()->user()?->hasPermission(AccountPermission::ManageTaxonomy);
    }

    /**
     * @return array{words: int, minutes: int, characters: int}
     */
    #[Computed]
    public function bodyStats(): array
    {
        $stripped = trim((string) preg_replace('/[`*_#>~\[\]\(\)!-]+/', ' ', strip_tags($this->body)));
        $words = $stripped === '' ? 0 : count(preg_split('/\s+/u', $stripped, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $wpm = max(1, (int) config('portfolio.blog.words_per_minute', 200));

        return [
            'words' => $words,
            'minutes' => max(1, (int) ceil($words / $wpm)),
            'characters' => mb_strlen($this->body),
        ];
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->ordered()->get();
    }

    /**
     * @return Collection<int, Tag>
     */
    #[Computed]
    public function selectedTags(): Collection
    {
        if ($this->tagIds === []) {
            return new Collection;
        }

        return Tag::query()->whereIn('id', $this->tagIds)->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Tag>
     */
    #[Computed]
    public function tagSuggestions(): Collection
    {
        return Tag::query()
            ->when($this->tagIds !== [], fn ($query) => $query->whereNotIn('id', $this->tagIds))
            ->orderByDesc('posts_count')
            ->orderBy('name')
            ->limit(12)
            ->get();
    }

    #[Computed]
    public function isPublished(): bool
    {
        return $this->post?->isPublished() ?? false;
    }

    #[Computed]
    public function lastSavedHuman(): string
    {
        if ($this->lastSavedAt === null) {
            return 'never';
        }

        try {
            return Carbon::parse($this->lastSavedAt)->diffForHumans();
        } catch (Throwable) {
            return 'recently';
        }
    }
}; ?>

<div
    x-data
    x-on:beforeunload.window="if ($wire.dirty) { $event.preventDefault(); $event.returnValue = ''; }"
    @if ($post?->exists && $dirty) wire:poll.30s="autosave" @endif
>
    <x-app.ui.header
        eyebrow="{{ $post?->exists ? 'Editing' : 'New post' }}"
        :title="$post?->exists ? $post->title : 'Untitled post'"
        :description="$post?->exists
            ? 'Last saved '.$this->lastSavedHuman
            : 'Draft a new post. Nothing is published until you say so.'"
    >
        <x-slot:actions>
            @if ($post?->exists && $post->isPublished())
                <flux:button variant="ghost" :href="route('blog.show', $post)" target="_blank" rel="noopener noreferrer" icon="arrow-top-right-on-square">
                    View live
                </flux:button>
            @endif

            <flux:button variant="ghost" :href="route('dashboard.posts.index')" wire:navigate>
                Cancel
            </flux:button>

            <flux:button
                variant="primary"
                x-on:click="window.dispatchEvent(new CustomEvent('editor-flush-sync')); $nextTick(() => $wire.save())"
                wire:loading.attr="disabled"
                icon="check"
            >
                <span wire:loading.remove wire:target="save">{{ $post?->exists ? 'Save changes' : 'Create post' }}</span>
                <span wire:loading wire:target="save">Saving…</span>
            </flux:button>
        </x-slot:actions>
    </x-app.ui.header>

    <x-app.ui.body>
        @if ($post?->exists)
            <div class="sui-card flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5">
                <span
                    @class([
                        'size-1.5 shrink-0 rounded-full',
                        'bg-sui-warning' => $dirty,
                        'bg-sui-success' => ! $dirty,
                    ])
                    aria-hidden="true"
                ></span>

                <p class="text-xs text-sui-muted" aria-live="polite">
                    @if ($dirty)
                        Unsaved changes (autosaves every 30s)
                    @else
                        Saved {{ $this->lastSavedHuman }}
                    @endif
                </p>

                <div class="ml-auto flex items-center gap-3">
                    <span class="font-mono text-2xs text-sui-muted">
                        {{ number_format($this->bodyStats['words']) }} words
                        · {{ $this->bodyStats['minutes'] }} min read
                    </span>

                    <button
                        type="button"
                        x-on:click="window.dispatchEvent(new CustomEvent('editor-flush-sync')); $nextTick(() => $wire.autosave())"
                        wire:loading.attr="disabled"
                        class="sui-focus sui-link text-xs"
                    >
                        Save now
                    </button>
                </div>
            </div>
        @endif

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
            {{-- Main editor column --}}
            <div class="min-w-0 space-y-4">
                <div>
                    <label for="post-title" class="sr-only">Title</label>
                    <input
                        id="post-title"
                        type="text"
                        wire:model.live.debounce.500ms="title"
                        wire:blur="syncSlugFromTitle"
                        placeholder="Post title"
                        autocomplete="off"
                        @error('title') aria-invalid="true" aria-describedby="post-title-error" @enderror
                        class="sui-control w-full px-4 py-3 text-xl font-semibold tracking-tightest"
                    />
                    @error('title')
                        <p id="post-title-error" role="alert" class="mt-2 text-xs leading-normal text-sui-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sui-well flex items-center gap-2 px-3 py-2 focus-within:ring-2 focus-within:ring-sui-accent/40">
                    <span class="shrink-0 font-mono text-2xs text-sui-muted">
                        /blog/
                    </span>
                    <label for="post-slug" class="sr-only">Slug</label>
                    <input
                        id="post-slug"
                        type="text"
                        wire:model.blur="slug"
                        placeholder="post-slug"
                        autocomplete="off"
                        @error('slug') aria-invalid="true" aria-describedby="post-slug-error" @enderror
                        class="min-w-0 flex-1 bg-transparent font-mono text-xs text-sui-ink placeholder:text-sui-muted focus:outline-none"
                    />
                    @if ($post?->exists && $post->isPublished())
                        <span class="shrink-0 text-2xs leading-normal text-sui-warning-ink" title="Changing the slug of a published post breaks existing links">
                            live URL
                        </span>
                    @endif
                </div>
                @error('slug')
                    <p id="post-slug-error" role="alert" class="-mt-2 text-xs leading-normal text-sui-danger">{{ $message }}</p>
                @enderror

                <x-app.ui.editor.rich-text
                    model="body"
                    label="Article body"
                    :value="$body"
                    placeholder="# Start writing

Markdown is supported: headings, lists, tables, code fences, blockquotes, and links."
                />
            </div>

            {{-- Sidebar: publishing controls --}}
            <div class="space-y-4">
                <div class="sui-card p-5">
                    <h2 class="sui-label">Status</h2>

                    <div class="mt-4 space-y-2">
                        @foreach (PostStatus::cases() as $case)
                            @continue($case === PostStatus::Published && ! $this->canPublish && $savedStatus !== PostStatus::Published->value)
                            @continue($case === PostStatus::Archived && ! $post?->exists)

                            <label @class([
                                'flex cursor-pointer items-start gap-3 rounded-md border p-3 transition duration-150 ease-soft',
                                '!border-sui-accent/40 bg-sui-accent-soft' => $intendedStatus === $case->value,
                                'border-sui-hairline hover:border-sui-border' => $intendedStatus !== $case->value,
                            ])>
                                <input
                                    type="radio"
                                    name="intended-status"
                                    value="{{ $case->value }}"
                                    wire:click="setStatus('{{ $case->value }}')"
                                    @checked($intendedStatus === $case->value)
                                    class="sui-focus mt-0.5 size-4 shrink-0 accent-sui-accent"
                                />

                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-sui-ink">
                                        {{ $case->label() }}
                                    </span>
                                    <span class="mt-0.5 block text-xs leading-normal text-sui-muted">
                                        @if ($case === PostStatus::Draft)
                                            Only visible in your workspace.
                                        @elseif ($case === PostStatus::Published)
                                            Visible to everyone on the public site.
                                        @else
                                            Retired from public listings but preserved.
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>

                    @unless ($this->canPublish)
                        <p class="mt-3 text-xs leading-normal text-sui-muted">
                            Your account role can save drafts. Publishing requires a Seller or Admin role.
                        </p>
                    @endunless

                    @if ($post?->exists && $intendedStatus !== $savedStatus)
                        <p class="mt-4 rounded-md border border-sui-warning/25 bg-sui-warning-soft px-3 py-2 text-xs leading-normal text-sui-warning-ink">
                            Status changes from {{ PostStatus::from($savedStatus)->label() }} on save.
                        </p>
                    @endif

                    @if ($this->canFeature)
                        <div class="mt-5 border-t border-sui-hairline pt-5">
                            <label class="flex cursor-pointer items-center justify-between gap-3">
                                <span>
                                    <span class="block text-sm font-medium text-sui-ink">Featured</span>
                                    <span class="mt-0.5 block text-xs leading-normal text-sui-muted">Shown as the lead post on the landing page.</span>
                                </span>

                                <input
                                    type="checkbox"
                                    wire:model.live="isFeatured"
                                    class="sui-focus size-4 shrink-0 accent-sui-accent"
                                />
                            </label>
                        </div>
                    @endif
                </div>

                {{-- Category --}}
                <div class="sui-card p-5">
                    <label for="post-category" class="sui-control-label">
                        Category
                    </label>

                    <select
                        id="post-category"
                        wire:model.live="categoryId"
                        class="sui-control mt-4 w-full"
                    >
                        <option value="">No category</option>
                        @foreach ($this->categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>

                    <p class="mt-2 sui-help">
                        Categories are broad topics. Use tags for specifics.
                    </p>
                </div>

                {{-- Tags --}}
                <div class="sui-card p-5">
                    <h2 class="sui-label">Tags</h2>

                    @if ($this->selectedTags->isNotEmpty())
                        <ul class="mt-4 flex flex-wrap gap-1.5">
                            @foreach ($this->selectedTags as $tag)
                                <li wire:key="selected-tag-{{ $tag->id }}">
                                    <button
                                        type="button"
                                        wire:click="removeTag({{ $tag->id }})"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-md border border-sui-hairline bg-sui-well px-2.5 py-0.5 font-mono text-xs text-sui-ink transition hover:border-sui-danger/50 hover:text-sui-danger"
                                        title="Remove {{ $tag->name }}"
                                    >
                                        {{ $tag->name }}
                                        <flux:icon name="x-mark" class="size-3" />
                                        <span class="sr-only">Remove {{ $tag->name }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-4 sui-help">No tags attached yet.</p>
                    @endif

                    @if ($this->canManageTaxonomy)
                        <div class="mt-4 flex gap-2">
                            <label for="tag-input" class="sr-only">Add tags</label>
                            <input
                                id="tag-input"
                                type="text"
                                wire:model="tagInput"
                                wire:keydown.enter.prevent="addTag"
                                placeholder="Add tags (comma-separated)…"
                                autocomplete="off"
                                class="sui-control min-w-0 flex-1 !py-1.5 text-xs"
                            />
                            <flux:button size="xs" variant="ghost" wire:click="addTag" icon="plus" aria-label="Add tag" />
                        </div>
                    @endif

                    @if ($this->tagSuggestions->isNotEmpty())
                        <div class="mt-4 border-t border-sui-hairline pt-4">
                            <p class="sui-label">Suggestions</p>
                            <ul class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($this->tagSuggestions as $tag)
                                    <li wire:key="suggested-tag-{{ $tag->id }}">
                                        <button
                                            type="button"
                                            wire:click="addSuggestedTag({{ $tag->id }})"
                                            class="sui-focus rounded-md border border-dashed border-sui-border px-2 py-0.5 font-mono text-2xs text-sui-muted transition duration-150 ease-soft hover:border-sui-accent hover:text-sui-accent-ink"
                                        >
                                            + {{ $tag->name }}
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                {{-- Excerpt --}}
                <div class="sui-card p-5">
                    <label for="post-excerpt" class="sui-control-label">
                        Excerpt
                    </label>

                    <textarea
                        id="post-excerpt"
                        wire:model.blur="excerpt"
                        rows="4"
                        placeholder="Shown on cards, in search results, and in share previews. Left blank, it is derived from the first paragraph."
                        @error('excerpt') aria-invalid="true" aria-describedby="post-excerpt-error" @enderror
                        class="sui-control mt-4 w-full resize-y text-xs leading-normal"
                    ></textarea>

                    @error('excerpt')
                        <p id="post-excerpt-error" role="alert" class="mt-2 text-xs leading-normal text-sui-danger">{{ $message }}</p>
                    @enderror

                    <p class="mt-2 font-mono text-2xs tabular-nums text-sui-muted">
                        {{ mb_strlen($excerpt) }} / 500
                    </p>
                </div>

                {{-- Danger zone --}}
                @if ($post?->exists)
                    <div class="rounded-xl border border-sui-danger/25 bg-sui-danger-soft p-5" x-data="{ confirming: false }">
                        <h2 class="text-2xs font-semibold uppercase tracking-wide text-sui-danger">
                            Danger zone
                        </h2>

                        <p class="mt-3 text-xs leading-normal text-sui-muted">
                            Moving this post to Trash removes it immediately from public listings. You can restore it from the Trash tab.
                        </p>

                        <div class="mt-4">
                            <template x-if="! confirming">
                                <flux:button variant="danger" size="xs" x-on:click="confirming = true" icon="trash">
                                    Move to trash
                                </flux:button>
                            </template>

                            <template x-if="confirming">
                                <div class="space-y-3">
                                    <p class="text-xs font-medium text-sui-danger">
                                        Move “{{ Str::limit($post->title, 32) }}” to trash?
                                    </p>
                                    <div class="flex gap-2">
                                        <flux:button variant="danger" size="xs" wire:click="delete" wire:loading.attr="disabled">
                                            Yes, move to trash
                                        </flux:button>
                                        <flux:button variant="ghost" size="xs" x-on:click="confirming = false">
                                            Cancel
                                        </flux:button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </x-app.ui.body>
</div>
