<?php

use App\Enums\AccountPermission;
use App\Enums\LicenseType;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\SiteSettings;
use App\Support\MarkdownRenderer;
use App\Support\Money;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Layout('layouts::seller.dashboard')] #[Title('Package Editor')] class extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?Product $product = null;

    public string $name = '';

    public string $slug = '';

    public string $tagline = '';

    public string $description = '';

    public ?int $productCategoryId = null;

    public string $pricingModel = 'one_time';

    public string $price = '29.00';

    public string $currency = 'USD';

    public string $licenseType = 'commercial';

    public string $version = '1.0.0';

    public string $changelog = '';

    public string $composerPackage = '';

    public string $docsUrl = '';

    public string $demoUrl = '';

    public string $featuresText = '';

    public string $requirementsText = '';

    public string $status = 'published';

    public ?TemporaryUploadedFile $artifact = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::CreateProduct), 403);
    }

    public function mount(?Product $product = null): void
    {
        app(Seo::class)->set([
            'title' => $product !== null && $product->exists ? 'Edit Package' : 'New Package',
            'noindex' => true,
        ]);

        if ($product !== null && $product->exists) {
            Gate::authorize('update', $product);
            $this->product = $product;
            $this->name = $product->name;
            $this->slug = $product->slug;
            $this->tagline = $product->tagline;
            $this->description = $product->description;
            $this->productCategoryId = $product->product_category_id;
            $this->pricingModel = $product->pricing_model->value;
            $this->price = number_format($product->price_cents / 100, 2, '.', '');
            $this->currency = $product->currency;
            $this->licenseType = $product->license_type->value;
            $this->version = $product->version;
            $this->changelog = (string) ($product->changelog ?? '');
            $this->composerPackage = (string) ($product->composer_package ?? '');
            $this->docsUrl = (string) ($product->docs_url ?? '');
            $this->demoUrl = (string) ($product->demo_url ?? '');
            $this->featuresText = implode("\n", $product->features_json ?? []);
            $this->requirementsText = implode("\n", $product->requirements_json ?? []);
            $this->status = $product->status->value;
        } else {
            Gate::authorize('create', Product::class);
            $this->currency = app(SiteSettings::class)->defaultCurrency();
        }
    }

    /**
     * @return Collection<int, ProductCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return ProductCategory::query()->active()->get();
    }

    public function save(MarkdownRenderer $renderer): void
    {
        $user = auth()->user();
        $isUpdate = $this->product !== null && $this->product->exists;

        if ($isUpdate) {
            Gate::authorize('update', $this->product);
        } else {
            Gate::authorize('create', Product::class);
        }

        if (trim($this->slug) === '' && trim($this->name) !== '') {
            $this->slug = Product::generateUniqueSlug($this->name, $this->product?->id);
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => [
                'required',
                'string',
                'max:200',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('products', 'slug')->ignore($this->product?->id),
            ],
            'tagline' => ['required', 'string', 'max:280'],
            'description' => ['required', 'string', 'max:100000'],
            'productCategoryId' => ['nullable', 'integer', 'exists:product_categories,id'],
            'pricingModel' => ['required', Rule::enum(PricingModel::class)],
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'currency' => ['required', 'in:USD,BDT,EUR,GBP'],
            'licenseType' => ['required', Rule::enum(LicenseType::class)],
            'version' => ['required', 'string', 'max:32', 'regex:/^[0-9A-Za-z][0-9A-Za-z._-]{0,31}$/', 'not_regex:/\.\./'],
            'changelog' => ['nullable', 'string', 'max:5000'],
            'composerPackage' => ['nullable', 'string', 'max:180'],
            'docsUrl' => ['nullable', 'url:http,https', 'max:500'],
            'demoUrl' => ['nullable', 'url:http,https', 'max:500'],
            'featuresText' => ['nullable', 'string', 'max:4000'],
            'requirementsText' => ['nullable', 'string', 'max:4000'],
            'status' => ['required', Rule::in([ProductStatus::Draft->value, ProductStatus::Published->value, ProductStatus::Archived->value])],
            'artifact' => ['nullable', 'file', 'max:12288', 'mimes:zip,gz,tar,pdf,txt,md'],
        ]);

        $targetStatus = ProductStatus::from($validated['status']);
        $model = $this->product ?? new Product;

        if (! $model->exists) {
            $model->forceFill(['user_id' => $user->id]);
        }

        if ($targetStatus === ProductStatus::Published) {
            Gate::authorize('publish', $model);
        }

        $pricing = PricingModel::from($validated['pricingModel']);
        $priceCents = $pricing === PricingModel::Free ? 0 : Money::parseToCents((string) ($validated['price'] ?? '0'));

        $features = array_slice(array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $this->featuresText) ?: []))), 0, 30);
        $requirements = array_slice(array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $this->requirementsText) ?: []))), 0, 30);

        $attributes = [
            'user_id' => $model->exists ? $model->user_id : $user->id,
            'product_category_id' => $validated['productCategoryId'],
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'tagline' => $validated['tagline'],
            'description' => $validated['description'],
            'description_html' => $renderer->render($validated['description']),
            'pricing_model' => $pricing,
            'price_cents' => $priceCents,
            'currency' => strtoupper($validated['currency']),
            'license_type' => LicenseType::from($validated['licenseType']),
            'version' => $validated['version'],
            'changelog' => $validated['changelog'] ?: null,
            'composer_package' => $validated['composerPackage'] ?: null,
            'docs_url' => $validated['docsUrl'] ?: null,
            'demo_url' => $validated['demoUrl'] ?: null,
            'features_json' => $features,
            'requirements_json' => $requirements,
            'status' => $targetStatus,
            'published_at' => $targetStatus === ProductStatus::Published ? ($model->published_at ?? now()) : $model->published_at,
        ];

        $lock = Cache::lock('seller:save-product:'.$user->id, 10);

        try {
            $lock->block(5);

            if (! $isUpdate) {
                Gate::authorize('create', Product::class);
            }

            if ($this->artifact !== null) {
                $safeExt = strtolower((string) $this->artifact->guessExtension());
                if (! in_array($safeExt, ['zip', 'gz', 'tar', 'pdf', 'txt', 'md'], true)) {
                    $clientExt = strtolower((string) $this->artifact->getClientOriginalExtension());
                    $safeExt = in_array($clientExt, ['zip', 'gz', 'tar', 'pdf', 'txt', 'md'], true) ? $clientExt : 'txt';
                }

                $realPath = $this->artifact->getRealPath();
                if ($safeExt === 'pdf') {
                    $header = is_string($realPath) && is_readable($realPath) ? file_get_contents($realPath, false, null, 0, 5) : false;
                    if ($header !== '%PDF-') {
                        $this->addError('artifact', __('Uploaded PDF archive failed %PDF header verification.'));

                        return;
                    }
                }

                if ($model->artifact_path !== null && str_starts_with($model->artifact_path, 'products/') && ! str_contains($model->artifact_path, '..')) {
                    Storage::disk($model->artifact_disk ?: 'local')->delete($model->artifact_path);
                }

                $storedPath = $this->artifact->storeAs('products', Str::uuid().'.'.$safeExt, 'local');

                if (is_string($storedPath)) {
                    $base = pathinfo(basename($this->artifact->getClientOriginalName()), PATHINFO_FILENAME);
                    $cleanBase = preg_replace('/[^A-Za-z0-9._-]/', '-', $base) ?: $validated['slug'];
                    $cleanBase = trim($cleanBase, '.-') ?: $validated['slug'];

                    $attributes['artifact_disk'] = 'local';
                    $attributes['artifact_path'] = $storedPath;
                    $attributes['artifact_name'] = $cleanBase.'.'.$safeExt;
                    $attributes['artifact_size'] = $this->artifact->getSize();
                }
            } elseif (! $model->exists) {
                // Generate a clean starter readme artifact under a random UUID filename (zero path traversal).
                $readme = "{$validated['name']} v{$validated['version']}\n{$validated['tagline']}\n";
                $path = 'products/'.Str::uuid().'.txt';
                Storage::disk('local')->put($path, $readme);
                $attributes['artifact_disk'] = 'local';
                $attributes['artifact_path'] = $path;
                $attributes['artifact_name'] = $validated['slug'].'-v'.$validated['version'].'.txt';
                $attributes['artifact_size'] = strlen($readme);
            }

            $model->forceFill($attributes)->save();
            $this->product = $model;
            $this->artifact = null;
        } finally {
            $lock->release();
        }

        Flux::toast(variant: 'success', text: __('Package saved.'));
        $this->redirectRoute('seller.products.index', navigate: true);
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Seller Studio"
        :title="$product ? 'Edit package' : 'New package'"
        description="Configure pricing, licensing, documentation, and a private downloadable release archive."
        :breadcrumbs="[
            ['label' => 'Seller Studio', 'href' => route('seller.dashboard')],
            ['label' => 'Packages', 'href' => route('seller.products.index')],
            ['label' => $product ? $product->name : 'Create'],
        ]"
    />

    <x-app.ui.body max="prose">
        <form wire:submit="save" class="space-y-6">
            <x-app.ui.section title="Package identity" icon="cube">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="prod-name" class="sui-label">{{ __('Package name') }}</label>
                        <input id="prod-name" type="text" wire:model="name" required class="sui-control mt-1.5 w-full" placeholder="e.g. Horizon Telemetry Pack" />
                        @error('name') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="prod-slug" class="sui-label">{{ __('URL slug (auto if blank)') }}</label>
                        <input id="prod-slug" type="text" wire:model="slug" class="sui-control mt-1.5 w-full font-mono text-xs" placeholder="horizon-telemetry-pack" />
                        @error('slug') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="prod-cat" class="sui-label">{{ __('Category') }}</label>
                        <select id="prod-cat" wire:model="productCategoryId" class="sui-control mt-1.5 w-full">
                            <option value="">{{ __('Uncategorized') }}</option>
                            @foreach ($this->categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="prod-tagline" class="sui-label">{{ __('Tagline') }}</label>
                        <input id="prod-tagline" type="text" wire:model="tagline" required class="sui-control mt-1.5 w-full" />
                        @error('tagline') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="prod-desc" class="sui-label">{{ __('Full description (Markdown)') }}</label>
                        <textarea id="prod-desc" rows="7" wire:model="description" required class="sui-control mt-1.5 w-full font-mono text-xs"></textarea>
                        @error('description') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-app.ui.section>

            <x-app.ui.section title="Pricing, license & release" icon="banknotes">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="prod-pricing" class="sui-label">{{ __('Pricing model') }}</label>
                        <select id="prod-pricing" wire:model.live="pricingModel" class="sui-control mt-1.5 w-full">
                            @foreach (PricingModel::cases() as $pm)
                                <option value="{{ $pm->value }}">{{ $pm->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="prod-price" class="sui-label">{{ __('Price') }}</label>
                        <input id="prod-price" type="number" step="0.01" min="0" wire:model="price" @disabled($pricingModel === 'free') class="sui-control mt-1.5 w-full font-mono" />
                        @error('price') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="prod-currency" class="sui-label">{{ __('Currency') }}</label>
                        <select id="prod-currency" wire:model="currency" class="sui-control mt-1.5 w-full font-mono">
                            <option value="USD">USD ($)</option>
                            <option value="BDT">BDT (৳)</option>
                            <option value="EUR">EUR (€)</option>
                            <option value="GBP">GBP (£)</option>
                        </select>
                    </div>

                    <div>
                        <label for="prod-license" class="sui-label">{{ __('License') }}</label>
                        <select id="prod-license" wire:model="licenseType" class="sui-control mt-1.5 w-full">
                            @foreach (LicenseType::cases() as $lt)
                                <option value="{{ $lt->value }}">{{ $lt->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="prod-version" class="sui-label">{{ __('Version') }}</label>
                        <input id="prod-version" type="text" wire:model="version" required class="sui-control mt-1.5 w-full font-mono" />
                    </div>

                    <div>
                        <label for="prod-status" class="sui-label">{{ __('Status') }}</label>
                        <select id="prod-status" wire:model="status" class="sui-control mt-1.5 w-full">
                            <option value="published">{{ __('Published') }}</option>
                            <option value="draft">{{ __('Draft') }}</option>
                            <option value="archived">{{ __('Archived') }}</option>
                        </select>
                    </div>

                    <div class="sm:col-span-3">
                        <label for="prod-artifact" class="sui-label">{{ __('Protected release archive (.zip, .tar.gz, .pdf, .txt — private storage)') }}</label>
                        <input id="prod-artifact" type="file" wire:model="artifact" class="mt-1.5 block w-full text-xs text-sui-body" />
                        @if ($product?->artifact_name)
                            <p class="mt-1 font-mono text-2xs text-sui-muted">{{ __('Current file:') }} {{ $product->artifact_name }}</p>
                        @endif
                        @error('artifact') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-app.ui.section>

            <x-app.ui.section title="Features, requirements & links" icon="document-text">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="prod-features" class="sui-label">{{ __('Key features (one per line)') }}</label>
                        <textarea id="prod-features" rows="4" wire:model="featuresText" class="sui-control mt-1.5 w-full text-xs"></textarea>
                    </div>
                    <div>
                        <label for="prod-reqs" class="sui-label">{{ __('Requirements (one per line)') }}</label>
                        <textarea id="prod-reqs" rows="4" wire:model="requirementsText" class="sui-control mt-1.5 w-full text-xs"></textarea>
                    </div>
                    <div>
                        <label for="prod-composer" class="sui-label">{{ __('Composer package (optional)') }}</label>
                        <input id="prod-composer" type="text" wire:model="composerPackage" class="sui-control mt-1.5 w-full font-mono text-xs" placeholder="vendor/package" />
                    </div>
                    <div>
                        <label for="prod-docs" class="sui-label">{{ __('Documentation URL (optional)') }}</label>
                        <input id="prod-docs" type="url" wire:model="docsUrl" class="sui-control mt-1.5 w-full text-xs" placeholder="https://..." />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="prod-demo" class="sui-label">{{ __('Live demo URL (optional)') }}</label>
                        <input id="prod-demo" type="url" wire:model="demoUrl" class="sui-control mt-1.5 w-full text-xs" placeholder="https://demo.example.com" />
                        @error('demoUrl') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="prod-changelog" class="sui-label">{{ __('Changelog') }}</label>
                        <textarea id="prod-changelog" rows="3" wire:model="changelog" class="sui-control mt-1.5 w-full font-mono text-xs"></textarea>
                    </div>
                </div>
            </x-app.ui.section>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('seller.products.index') }}" wire:navigate class="rounded-md border border-sui-hairline px-4 py-2 text-xs font-medium text-sui-body">
                    {{ __('Cancel') }}
                </a>
                <button type="submit" class="sui-focus rounded-md bg-sui-accent px-5 py-2 text-xs font-semibold text-sui-ink-on-accent">
                    {{ $product ? __('Update package') : __('Create package') }}
                </button>
            </div>
        </form>
    </x-app.ui.body>
</div>
