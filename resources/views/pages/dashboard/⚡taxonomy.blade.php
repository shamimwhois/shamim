<?php

use App\Enums\AccountPermission;
use App\Models\Category;
use App\Models\Tag;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Taxonomy management: categories and tags.
 *
 * Deletion rules are enforced atomically:
 *   - A category referenced by any post (including trashed posts) cannot be
 *     deleted until those posts are reassigned.
 *   - A tag may be renamed or deleted cleanly; pivot rows cascade safely.
 */
new #[Layout('layouts::app.dashboard')] #[Title('Taxonomy')] class extends Component
{
    private const array PALETTE_VALUES = ['', 'teal', 'cyan', 'violet', 'rose', 'amber', 'lime'];

    /** Category form (create or edit). */
    #[Locked]
    public ?int $editingCategoryId = null;

    public string $categoryName = '';

    public string $categoryDescription = '';

    public string $categoryColor = '';

    /** Tag bulk-create and inline rename state. */
    public string $tagNames = '';

    #[Locked]
    public ?int $editingTagId = null;

    public string $editingTagName = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::ManageTaxonomy), 403);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Taxonomy',
            'description' => 'Manage categories and tags.',
            'noindex' => true,
        ]);
    }

    /**
     * Load a category into the form for editing.
     */
    public function editCategory(int $categoryId): void
    {
        $category = Category::query()->findOrFail($categoryId);

        $this->editingCategoryId = $category->id;
        $this->categoryName = $category->name;
        $this->categoryDescription = $category->description ?? '';
        $this->categoryColor = $category->color ?? '';
        $this->resetValidation(['categoryName', 'categoryDescription', 'categoryColor']);

        unset($this->categories);
    }

    /**
     * Clear the category form.
     */
    public function resetCategoryForm(): void
    {
        $this->reset('editingCategoryId', 'categoryName', 'categoryDescription', 'categoryColor');
        $this->resetValidation(['categoryName', 'categoryDescription', 'categoryColor']);
    }

    /**
     * Create or update a category.
     */
    public function saveCategory(): void
    {
        $this->categoryName = trim($this->categoryName);
        $this->categoryDescription = trim($this->categoryDescription);
        $this->categoryColor = trim($this->categoryColor);

        $this->validate([
            'categoryName' => ['required', 'string', 'max:80'],
            'categoryDescription' => ['nullable', 'string', 'max:500'],
            'categoryColor' => ['nullable', 'string', Rule::in(self::PALETTE_VALUES)],
        ]);

        $name = $this->categoryName;

        $duplicate = Category::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name, 'UTF-8')])
            ->when($this->editingCategoryId !== null, fn ($query) => $query->whereKeyNot($this->editingCategoryId))
            ->exists();

        if ($duplicate) {
            $this->addError('categoryName', __('A category with that name already exists.'));

            return;
        }

        try {
            if ($this->editingCategoryId !== null) {
                $category = Category::query()->findOrFail($this->editingCategoryId);

                $category->update([
                    'name' => $name,
                    'description' => $this->categoryDescription !== '' ? $this->categoryDescription : null,
                    'color' => $this->categoryColor !== '' ? $this->categoryColor : null,
                ]);

                Flux::toast(variant: 'success', text: __('Category updated.'));
            } else {
                Category::query()->create([
                    'name' => $name,
                    'slug' => Category::generateUniqueSlug($name),
                    'description' => $this->categoryDescription !== '' ? $this->categoryDescription : null,
                    'color' => $this->categoryColor !== '' ? $this->categoryColor : null,
                ]);

                Flux::toast(variant: 'success', text: __('Category created.'));
            }
        } catch (UniqueConstraintViolationException) {
            $this->addError('categoryName', __('A category with that name already exists.'));

            return;
        }

        $this->resetCategoryForm();

        unset($this->categories);
    }

    /**
     * Delete a category if zero posts (including soft-deleted drafts) reference it.
     */
    public function deleteCategory(int $categoryId): void
    {
        $deleted = DB::transaction(function () use ($categoryId): int|bool {
            $category = Category::query()->findOrFail($categoryId);
            $referencingCount = $category->posts()->withTrashed()->count();

            if ($referencingCount > 0) {
                return $referencingCount;
            }

            $category->delete();

            return true;
        });

        if (is_int($deleted)) {
            Flux::toast(
                variant: 'danger',
                text: trans_choice(
                    'This category still has :count post. Move it first.|This category still has :count posts. Move them first.',
                    $deleted,
                    ['count' => $deleted],
                ),
            );

            return;
        }

        if ($this->editingCategoryId === $categoryId) {
            $this->resetCategoryForm();
        }

        unset($this->categories);

        Flux::toast(variant: 'success', text: __('Category deleted.'));
    }

    /**
     * Create tags from a comma- or newline-separated list.
     */
    public function createTags(): void
    {
        $this->tagNames = trim($this->tagNames);

        $this->validate([
            'tagNames' => ['required', 'string', 'max:500'],
        ]);

        $entries = collect(preg_split('/[\r\n,]+/', $this->tagNames) ?: [])
            ->map(fn (string $name): string => trim($name))
            ->filter(fn (string $name): bool => $name !== '')
            ->values();

        if ($entries->isEmpty()) {
            $this->addError('tagNames', __('Enter at least one valid tag name.'));

            return;
        }

        $created = 0;
        $skipped = 0;
        $seenSlugs = [];

        DB::transaction(function () use ($entries, &$created, &$skipped, &$seenSlugs): void {
            foreach ($entries as $rawName) {
                $name = Str::limit($rawName, 80, '');
                $slug = Str::slug($name);

                if ($slug === '' || isset($seenSlugs[$slug])) {
                    $skipped++;

                    continue;
                }

                $seenSlugs[$slug] = true;

                $exists = Tag::query()
                    ->where('slug', $slug)
                    ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name, 'UTF-8')])
                    ->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                try {
                    Tag::query()->create([
                        'name' => $name,
                        'slug' => $slug,
                    ]);
                    $created++;
                } catch (UniqueConstraintViolationException) {
                    $skipped++;
                }
            }
        });

        $this->reset('tagNames');
        $this->resetValidation('tagNames');

        unset($this->tags);

        Flux::toast(
            variant: 'success',
            text: __(':created created, :skipped skipped.', ['created' => $created, 'skipped' => $skipped]),
        );
    }

    /**
     * Start renaming an existing tag inline.
     */
    public function editTag(int $tagId): void
    {
        $tag = Tag::query()->findOrFail($tagId);

        $this->editingTagId = $tag->id;
        $this->editingTagName = $tag->name;
        $this->resetValidation('editingTagName');
    }

    /**
     * Cancel inline tag editing.
     */
    public function cancelTagEdit(): void
    {
        $this->reset('editingTagId', 'editingTagName');
        $this->resetValidation('editingTagName');
    }

    /**
     * Persist a renamed tag (preserving its existing slug for stable URLs).
     */
    public function saveTag(): void
    {
        if ($this->editingTagId === null) {
            return;
        }

        $this->editingTagName = trim($this->editingTagName);

        $this->validate([
            'editingTagName' => ['required', 'string', 'max:80'],
        ]);

        $duplicate = Tag::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($this->editingTagName, 'UTF-8')])
            ->whereKeyNot($this->editingTagId)
            ->exists();

        if ($duplicate) {
            $this->addError('editingTagName', __('A tag with that name already exists.'));

            return;
        }

        $tag = Tag::query()->findOrFail($this->editingTagId);
        $tag->update(['name' => $this->editingTagName]);

        $this->cancelTagEdit();
        unset($this->tags);

        Flux::toast(variant: 'success', text: __('Tag updated.'));
    }

    /**
     * Delete a tag. Safe even when in use: pivot rows cascade and posts remain.
     */
    public function deleteTag(int $tagId): void
    {
        $tag = Tag::query()->findOrFail($tagId);
        $tag->delete();

        if ($this->editingTagId === $tagId) {
            $this->cancelTagEdit();
        }

        unset($this->tags);

        Flux::toast(variant: 'success', text: __('Tag deleted.'));
    }

    /**
     * All categories with total post counts.
     *
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()
            ->ordered()
            ->withCount('posts as total_posts_count')
            ->get();
    }

    /**
     * All tags with total post counts, most used first.
     *
     * @return Collection<int, Tag>
     */
    #[Computed]
    public function tags(): Collection
    {
        return Tag::query()
            ->withCount('posts as total_posts_count')
            ->orderByDesc('total_posts_count')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function isEditingCategory(): bool
    {
        return $this->editingCategoryId !== null;
    }

    /**
     * Palette for category accents.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function palette(): array
    {
        return [
            ['value' => '', 'label' => 'None'],
            ['value' => 'teal', 'label' => 'Teal'],
            ['value' => 'cyan', 'label' => 'Cyan'],
            ['value' => 'violet', 'label' => 'Violet'],
            ['value' => 'rose', 'label' => 'Rose'],
            ['value' => 'amber', 'label' => 'Amber'],
            ['value' => 'lime', 'label' => 'Lime'],
        ];
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Content"
        title="Taxonomy"
        description="Categories are broad topics a reader browses; tags are specifics they search. A post has one category and any number of tags."
        :breadcrumbs="[['label' => __('Content')], ['label' => __('Taxonomy')]]"
    />

    <x-app.ui.body>
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            {{-- ========================================================= --
             | Categories
             --}}
            <section aria-labelledby="categories-heading" class="sui-card overflow-hidden">
                <div class="flex items-center justify-between gap-4 border-b border-sui-hairline px-5 py-4">
                    <h2 id="categories-heading" class="text-sm font-semibold tracking-tight text-sui-ink">
                        Categories
                    </h2>
                    <span class="text-2xs tabular-nums text-sui-muted">
                        {{ $this->categories->count() }} total
                    </span>
                </div>

                <div class="space-y-3 border-b border-sui-hairline bg-sui-well/60 p-5">
                    <div>
                        <label for="category-name" class="sui-control-label">
                            {{ $this->isEditingCategory ? 'Rename category' : 'New category' }}
                        </label>
                        <input
                            id="category-name"
                            type="text"
                            wire:model="categoryName"
                            wire:keydown.enter.prevent="saveCategory"
                            placeholder="Architecture"
                            autocomplete="off"
                            @error('categoryName') aria-invalid="true" aria-describedby="category-name-error" @enderror
                            class="sui-control mt-2 w-full"
                        />
                        @error('categoryName')
                            <p id="category-name-error" role="alert" class="mt-1.5 text-xs leading-normal text-sui-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="category-description" class="sui-control-label">
                            Description
                        </label>
                        <textarea
                            id="category-description"
                            wire:model="categoryDescription"
                            rows="2"
                            placeholder="Shown on the blog index when this category is filtered."
                            @error('categoryDescription') aria-invalid="true" aria-describedby="category-desc-error" @enderror
                            class="sui-control mt-2 w-full resize-y text-xs leading-normal"
                        ></textarea>
                        @error('categoryDescription')
                            <p id="category-desc-error" role="alert" class="mt-1.5 text-xs leading-normal text-sui-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <span class="sui-control-label">Accent</span>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($this->palette() as $colour)
                                <button
                                    type="button"
                                    wire:click="$set('categoryColor', '{{ $colour['value'] }}')"
                                    @class([
                                        'sui-focus rounded-full border px-2.5 py-1 text-xs font-medium transition duration-150 ease-soft',
                                        'border-sui-accent/40 bg-sui-accent-soft text-sui-accent-ink' => $categoryColor === $colour['value'],
                                        'border-sui-hairline text-sui-muted hover:bg-sui-hover hover:text-sui-ink' => $categoryColor !== $colour['value'],
                                    ])
                                >
                                    {{ $colour['label'] }}
                                </button>
                            @endforeach
                        </div>
                        @error('categoryColor')
                            <p role="alert" class="mt-1.5 text-xs leading-normal text-sui-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center gap-2 pt-1">
                        <flux:button variant="primary" size="sm" wire:click="saveCategory" wire:loading.attr="disabled" icon="check">
                            {{ $this->isEditingCategory ? 'Save changes' : 'Create category' }}
                        </flux:button>

                        @if ($this->isEditingCategory)
                            <flux:button variant="ghost" size="sm" wire:click="resetCategoryForm">
                                Cancel
                            </flux:button>
                        @endif
                    </div>
                </div>

                @if ($this->categories->isEmpty())
                    <div class="sui-empty">
                        <p class="text-sm text-sui-muted">No categories yet.</p>
                    </div>
                @else
                    <ul class="divide-y divide-sui-hairline">
                        @foreach ($this->categories as $category)
                            <li
                                wire:key="category-{{ $category->id }}"
                                @class([
                                    'group flex items-start gap-4 px-5 py-4 transition duration-150 ease-soft',
                                    'bg-sui-accent-softer' => $editingCategoryId === $category->id,
                                ])
                            >
                                <span
                                    @class([
                                        'mt-1.5 size-2.5 shrink-0 rounded-full',
                                        'bg-teal-500' => $category->color === 'teal',
                                        'bg-cyan-500' => $category->color === 'cyan',
                                        'bg-violet-500' => $category->color === 'violet',
                                        'bg-rose-500' => $category->color === 'rose',
                                        'bg-amber-500' => $category->color === 'amber',
                                        'bg-lime-500' => $category->color === 'lime',
                                        'bg-sui-border' => blank($category->color),
                                    ])
                                    aria-hidden="true"
                                ></span>

                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-sui-ink">
                                        {{ $category->name }}
                                    </p>
                                    <p class="mt-0.5 font-mono text-2xs text-sui-muted">
                                        /{{ $category->slug }} · {{ $category->total_posts_count }} {{ Str::plural('post', $category->total_posts_count) }}
                                    </p>

                                    @if ($category->description)
                                        <p class="mt-1.5 line-clamp-2 text-xs leading-normal text-sui-muted">
                                            {{ $category->description }}
                                        </p>
                                    @endif
                                </div>

                                <div class="flex shrink-0 items-center gap-1" x-data="{ confirming: false }">
                                    <flux:button
                                        variant="ghost"
                                        size="xs"
                                        wire:click="editCategory({{ $category->id }})"
                                        icon="pencil-square"
                                        aria-label="{{ __('Edit :name', ['name' => $category->name]) }}"
                                    />

                                    <template x-if="! confirming">
                                        <flux:button
                                            variant="ghost"
                                            size="xs"
                                            x-on:click="confirming = true"
                                            icon="trash"
                                            class="!text-sui-danger"
                                            aria-label="{{ __('Delete :name', ['name' => $category->name]) }}"
                                        />
                                    </template>

                                    <template x-if="confirming">
                                        <div class="flex items-center gap-1">
                                            <flux:button
                                                variant="danger"
                                                size="xs"
                                                wire:click="deleteCategory({{ $category->id }})"
                                                wire:loading.attr="disabled"
                                            >
                                                Confirm
                                            </flux:button>
                                            <flux:button variant="ghost" size="xs" x-on:click="confirming = false">
                                                No
                                            </flux:button>
                                        </div>
                                    </template>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- ========================================================= --
             | Tags
             --}}
            <section aria-labelledby="tags-heading" class="sui-card overflow-hidden">
                <div class="flex items-center justify-between gap-4 border-b border-sui-hairline px-5 py-4">
                    <h2 id="tags-heading" class="text-sm font-semibold tracking-tight text-sui-ink">
                        Tags
                    </h2>
                    <span class="text-2xs tabular-nums text-sui-muted">
                        {{ $this->tags->count() }} total
                    </span>
                </div>

                <div class="border-b border-sui-hairline bg-sui-well/60 p-5">
                    <label for="tag-names" class="sui-control-label">
                        Add tags
                    </label>

                    <textarea
                        id="tag-names"
                        wire:model="tagNames"
                        rows="2"
                        placeholder="One per line, or comma separated: caching, queues, redis"
                        @error('tagNames') aria-invalid="true" aria-describedby="tag-names-error" @enderror
                        class="sui-control mt-2 w-full resize-y"
                    ></textarea>

                    @error('tagNames')
                        <p id="tag-names-error" role="alert" class="mt-1.5 text-xs leading-normal text-sui-danger">{{ $message }}</p>
                    @enderror

                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <flux:button variant="primary" size="sm" wire:click="createTags" wire:loading.attr="disabled" icon="plus">
                            Add tags
                        </flux:button>
                        <span class="text-2xs text-sui-muted">
                            Existing tags are skipped, not duplicated.
                        </span>
                    </div>
                </div>

                @if ($this->tags->isEmpty())
                    <div class="sui-empty">
                        <p class="text-sm text-sui-muted">No tags yet.</p>
                    </div>
                @else
                    @php
                        $maxTagUsage = (int) ($this->tags->max('total_posts_count') ?? 0);
                    @endphp
                    <ul class="divide-y divide-sui-hairline">
                        @foreach ($this->tags as $tag)
                            <li wire:key="tag-{{ $tag->id }}" class="sui-row flex items-center gap-3">
                                @if ($editingTagId === $tag->id)
                                    <div class="flex min-w-0 flex-1 items-center gap-2">
                                        <input
                                            type="text"
                                            wire:model="editingTagName"
                                            wire:keydown.enter.prevent="saveTag"
                                            wire:keydown.escape="cancelTagEdit"
                                            aria-label="{{ __('Rename tag :name', ['name' => $tag->name]) }}"
                                            class="sui-control !py-1 text-xs"
                                        />
                                        <flux:button variant="primary" size="xs" wire:click="saveTag">Save</flux:button>
                                        <flux:button variant="ghost" size="xs" wire:click="cancelTagEdit">Cancel</flux:button>
                                    </div>
                                    @error('editingTagName')
                                        <p role="alert" class="text-xs text-sui-danger">{{ $message }}</p>
                                    @enderror
                                @else
                                    <a
                                        href="{{ route('blog.index', ['tag' => $tag->slug]) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex shrink-0 items-center rounded-md border border-sui-hairline bg-sui-well px-2.5 py-0.5 font-mono text-xs text-sui-ink transition hover:border-sui-border-strong"
                                    >
                                        {{ $tag->name }}
                                    </a>

                                    <div class="hidden min-w-0 flex-1 items-center gap-2 sm:flex">
                                        <div class="h-1 flex-1 overflow-hidden rounded-full bg-sui-hover">
                                            <div
                                                class="h-full rounded-full bg-sui-accent"
                                                style="width: {{ $maxTagUsage > 0 ? max(4, ($tag->total_posts_count / $maxTagUsage) * 100) : 4 }}%"
                                            ></div>
                                        </div>
                                    </div>

                                    <span class="shrink-0 font-mono text-2xs tabular-nums text-sui-muted">
                                        {{ $tag->total_posts_count }}
                                    </span>

                                    <div class="flex shrink-0 items-center gap-1" x-data="{ confirming: false }">
                                        <flux:button
                                            variant="ghost"
                                            size="xs"
                                            wire:click="editTag({{ $tag->id }})"
                                            icon="pencil-square"
                                            aria-label="{{ __('Rename :name', ['name' => $tag->name]) }}"
                                        />

                                        <template x-if="! confirming">
                                            <flux:button
                                                variant="ghost"
                                                size="xs"
                                                x-on:click="confirming = true"
                                                icon="trash"
                                                class="!text-sui-muted hover:!text-sui-danger"
                                                aria-label="{{ __('Delete :name', ['name' => $tag->name]) }}"
                                            />
                                        </template>

                                        <template x-if="confirming">
                                            <div class="flex items-center gap-1">
                                                <flux:button
                                                    variant="danger"
                                                    size="xs"
                                                    wire:click="deleteTag({{ $tag->id }})"
                                                    wire:loading.attr="disabled"
                                                >
                                                    Delete
                                                </flux:button>
                                                <flux:button variant="ghost" size="xs" x-on:click="confirming = false">
                                                    No
                                                </flux:button>
                                            </div>
                                        </template>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </x-app.ui.body>
</div>
