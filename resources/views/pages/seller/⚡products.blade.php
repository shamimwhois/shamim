<?php

use App\Enums\AccountPermission;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::seller.dashboard')] #[Title('Packages')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::CreateProduct), 403);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Manage Packages',
            'noindex' => true,
        ]);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        $user = auth()->user();

        return Product::query()
            ->with(['category:id,name,slug', 'seller:id,name'])
            ->when(
                ! $user->hasPermission(AccountPermission::ManageAnyProduct),
                fn (Builder $q) => $q->where('user_id', $user->id),
            )
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', fn (Builder $q) => $q->search($this->search))
            ->latest('updated_at')
            ->paginate(12);
    }

    public function togglePublish(int $productId): void
    {
        $product = Product::query()->findOrFail($productId);
        Gate::authorize('publish', $product);

        if ($product->isPublished()) {
            $product->forceFill(['status' => ProductStatus::Draft])->save();
            Flux::toast(variant: 'success', text: __('Package moved to Draft.'));
        } else {
            $product->forceFill([
                'status' => ProductStatus::Published,
                'published_at' => $product->published_at ?? now(),
            ])->save();
            Flux::toast(variant: 'success', text: __('Package published to Marketplace.'));
        }

        unset($this->products);
    }

    public function deleteProduct(int $productId): void
    {
        $product = Product::query()->findOrFail($productId);
        Gate::authorize('delete', $product);

        $product->delete();
        unset($this->products);
        Flux::toast(variant: 'success', text: __('Package archived and removed from storefront.'));
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Seller Studio"
        title="Packages"
        description="Create, price, attach release archives, and publish digital packages."
        :breadcrumbs="[['label' => 'Seller Studio', 'href' => route('seller.dashboard')], ['label' => 'Packages']]"
    >
        <x-slot:actions>
            <a
                href="{{ route('seller.products.create') }}"
                wire:navigate
                class="sui-focus inline-flex items-center gap-1.5 rounded-md bg-sui-accent px-4 py-2 text-xs font-semibold text-sui-ink-on-accent"
            >
                <flux:icon name="plus" class="size-4" />
                {{ __('New package') }}
            </a>
        </x-slot:actions>
    </x-app.ui.header>

    <x-app.ui.body>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Search packages…') }}"
                aria-label="{{ __('Search packages') }}"
                class="sui-control w-full max-w-xs"
            />

            <div class="flex flex-wrap gap-1.5">
                @foreach (['' => 'All', 'published' => 'Published', 'draft' => 'Draft', 'archived' => 'Archived'] as $key => $label)
                    <button
                        type="button"
                        wire:click="$set('status', '{{ $key }}')"
                        @class([
                            'sui-focus rounded-md px-3 py-1.5 text-xs font-medium',
                            'bg-sui-accent text-sui-ink-on-accent' => $status === $key,
                            'border border-sui-hairline bg-sui-surface text-sui-body' => $status !== $key,
                        ])
                    >
                        {{ __($label) }}
                    </button>
                @endforeach
            </div>
        </div>

        <x-app.ui.section :padded="false">
            @if ($this->products->isEmpty())
                <div class="p-8">
                    <x-app.ui.empty-state
                        icon="cube"
                        title="No packages found"
                        description="Create your first package with pricing, licensing, and a downloadable release archive."
                    />
                </div>
            @else
                <div class="divide-y divide-sui-hairline">
                    @foreach ($this->products as $product)
                        <div wire:key="seller-prod-{{ $product->id }}" class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('seller.products.edit', $product->id) }}" wire:navigate class="text-sm font-semibold text-sui-ink hover:underline">
                                        {{ $product->name }}
                                    </a>
                                    <span class="font-mono text-2xs text-sui-muted">v{{ $product->version }}</span>
                                    <span @class([
                                        'sui-chip-success' => $product->status === ProductStatus::Published,
                                        'sui-chip-warning' => $product->status === ProductStatus::Submitted,
                                        'sui-chip-neutral' => in_array($product->status, [ProductStatus::Draft, ProductStatus::Archived], true),
                                    ])>
                                        {{ $product->status->label() }}
                                    </span>
                                </div>
                                <p class="mt-1 font-mono text-2xs text-sui-muted">
                                    {{ $product->formattedPrice() }}
                                    &middot; {{ $product->license_type->label() }}
                                    &middot; {{ $product->sales_count }} sales
                                    &middot; {{ $product->downloads_count }} downloads
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                @if ($product->isPublished())
                                    <a href="{{ route('marketplace.show', $product->slug) }}" wire:navigate class="rounded-md border border-sui-hairline px-2.5 py-1 text-xs text-sui-body hover:text-sui-ink">
                                        {{ __('View') }}
                                    </a>
                                @endif
                                <a href="{{ route('seller.products.edit', $product->id) }}" wire:navigate class="rounded-md border border-sui-hairline px-2.5 py-1 text-xs font-medium text-sui-ink">
                                    {{ __('Edit') }}
                                </a>
                                <button type="button" wire:click="togglePublish({{ $product->id }})" class="rounded-md border border-sui-hairline px-2.5 py-1 text-xs font-medium text-sui-body hover:text-sui-ink">
                                    {{ $product->isPublished() ? __('Unpublish') : __('Publish') }}
                                </button>
                                <button type="button" wire:click="deleteProduct({{ $product->id }})" wire:confirm="{{ __('Remove this package from the marketplace?') }}" class="rounded-md px-2 py-1 text-xs text-red-500 hover:underline">
                                    {{ __('Delete') }}
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="px-5 pb-5">
                    <x-app.ui.pagination :paginator="$this->products" label="Packages pagination" />
                </div>
            @endif
        </x-app.ui.section>
    </x-app.ui.body>
</div>
