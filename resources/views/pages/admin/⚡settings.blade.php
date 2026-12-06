<?php

use App\Enums\AccountPermission;
use App\Enums\AvailabilityStatus;
use App\Services\SiteSettings;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin.dashboard')] #[Title('Platform & Portfolio Settings')] class extends Component
{
    use WithFileUploads;

    public string $brandName = '';

    public string $brandMark = '';

    public string $portfolioName = '';

    public string $portfolioRole = '';

    public string $portfolioLocation = '';

    public string $availabilityStatus = 'open';

    public string $availabilityText = '';

    public string $workPreference = '';

    public string $timezone = '';

    public string $responseSla = '';

    // CV Management
    public string $cvMode = 'resume';

    public string $cvExternalUrl = '';

    public ?TemporaryUploadedFile $cvFile = null;

    public bool $hasUploadedCv = false;

    public string $cvFileName = '';

    public int $cvDownloadsCount = 0;

    // Commerce & Invoice Billing
    public string $businessName = '';

    public string $billingEmail = '';

    public string $businessAddress = '';

    public string $taxId = '';

    public string $defaultCurrency = 'USD';

    public string $taxRatePercent = '0.00';

    public string $invoiceFooter = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::AccessAdminPanel), 403);
    }

    public function mount(SiteSettings $settings): void
    {
        app(Seo::class)->set([
            'title' => 'Platform & Portfolio Settings',
            'noindex' => true,
        ]);

        $this->brandName = $settings->brandName();
        $this->brandMark = $settings->brandMark();
        $this->portfolioName = (string) ($settings->get('portfolio.name') ?? config('portfolio.author.name'));
        $this->portfolioRole = (string) ($settings->get('portfolio.role') ?? config('portfolio.author.role'));
        $this->portfolioLocation = (string) ($settings->get('portfolio.location') ?? config('portfolio.author.location'));
        $this->availabilityStatus = $settings->availabilityStatus()->value;
        $this->availabilityText = $settings->availabilityText();
        $this->workPreference = $settings->workPreference();
        $this->timezone = $settings->timezone();
        $this->responseSla = $settings->responseSla();

        $this->cvMode = $settings->cvMode();
        $this->cvExternalUrl = (string) ($settings->cvExternalUrl() ?? '');
        $this->hasUploadedCv = $settings->hasUploadedCv();
        $this->cvFileName = $settings->cvFileName();
        $this->cvDownloadsCount = $settings->cvDownloadsCount();

        $billing = $settings->invoiceBillingProfile();
        $this->businessName = $billing['business_name'];
        $this->billingEmail = $billing['email'];
        $this->businessAddress = $billing['address'];
        $this->taxId = $billing['tax_id'];
        $this->defaultCurrency = $settings->defaultCurrency();
        $this->taxRatePercent = number_format($settings->taxRateBps() / 100, 2, '.', '');
        $this->invoiceFooter = $billing['footer_note'];
    }

    public function savePortfolioAndBrand(SiteSettings $settings): void
    {
        $validated = $this->validate([
            'brandName' => ['required', 'string', 'max:80'],
            'brandMark' => ['required', 'string', 'max:32'],
            'portfolioName' => ['required', 'string', 'max:120'],
            'portfolioRole' => ['required', 'string', 'max:120'],
            'portfolioLocation' => ['required', 'string', 'max:120'],
            'availabilityStatus' => ['required', Rule::enum(AvailabilityStatus::class)],
            'availabilityText' => ['required', 'string', 'max:180'],
            'workPreference' => ['required', 'string', 'max:80'],
            'timezone' => ['required', 'string', 'max:80'],
            'responseSla' => ['required', 'string', 'max:80'],
        ]);

        $settings->setMany([
            'brand.name' => $validated['brandName'],
            'brand.short_name' => $validated['brandMark'],
            'portfolio.name' => $validated['portfolioName'],
            'portfolio.role' => $validated['portfolioRole'],
            'portfolio.location' => $validated['portfolioLocation'],
            'portfolio.availability_status' => $validated['availabilityStatus'],
            'portfolio.availability_text' => $validated['availabilityText'],
            'portfolio.work_preference' => $validated['workPreference'],
            'portfolio.timezone' => $validated['timezone'],
            'portfolio.response_sla' => $validated['responseSla'],
        ], 'portfolio', auth()->id());

        Flux::toast(variant: 'success', text: __('Brand & portfolio settings saved.'));
    }

    public function saveCvSettings(SiteSettings $settings): void
    {
        $rules = [
            'cvMode' => ['required', Rule::in(['uploaded', 'external', 'resume', 'hidden'])],
            'cvExternalUrl' => ['nullable', 'url:http,https', 'max:500'],
            'cvFile' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ];

        if ($this->cvMode === 'external') {
            $rules['cvExternalUrl'] = ['required', 'url:http,https', 'max:500'];
        }

        $validated = $this->validate($rules);

        if ($this->cvFile !== null) {
            $realPath = $this->cvFile->getRealPath();
            $header = is_string($realPath) && is_readable($realPath) ? file_get_contents($realPath, false, null, 0, 5) : false;

            if ($header !== '%PDF-') {
                $this->cvFile = null;
                $this->addError('cvFile', __('Uploaded file is not a valid PDF document (invalid %PDF header).'));

                return;
            }

            $oldPath = $settings->cvFilePath();
            if ($oldPath !== null && str_starts_with($oldPath, 'cv/') && ! str_contains($oldPath, '..')) {
                Storage::disk('local')->delete($oldPath);
            }

            $stored = $this->cvFile->storeAs('cv', 'resume-'.now()->format('Ymd-His').'.pdf', 'local');

            if (is_string($stored)) {
                $originalName = preg_replace('/[^A-Za-z0-9._-]/', '-', basename($this->cvFile->getClientOriginalName())) ?: 'CV.pdf';
                if (! str_ends_with(strtolower($originalName), '.pdf')) {
                    $originalName .= '.pdf';
                }

                $settings->setMany([
                    'cv.file_path' => $stored,
                    'cv.file_name' => $originalName,
                    'cv.updated_at' => now()->toIso8601String(),
                ], 'cv', auth()->id());

                $this->hasUploadedCv = true;
                $this->cvFileName = $originalName;
            }

            $this->cvFile = null;
        }

        if ($validated['cvMode'] === 'uploaded' && ! $this->hasUploadedCv) {
            $this->addError('cvFile', __('Please upload a PDF file before activating Uploaded PDF mode.'));

            return;
        }

        $settings->setMany([
            'cv.mode' => $validated['cvMode'],
            'cv.external_url' => $validated['cvExternalUrl'] ?: null,
        ], 'cv', auth()->id());

        Flux::toast(variant: 'success', text: __('CV delivery settings updated.'));
    }

    public function removeUploadedCv(SiteSettings $settings): void
    {
        $path = $settings->cvFilePath();

        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }

        $settings->setMany([
            'cv.file_path' => null,
            'cv.file_name' => null,
            'cv.updated_at' => null,
            'cv.mode' => $this->cvMode === 'uploaded' ? 'resume' : $this->cvMode,
        ], 'cv', auth()->id());

        $this->hasUploadedCv = false;
        $this->cvFileName = '';
        if ($this->cvMode === 'uploaded') {
            $this->cvMode = 'resume';
        }

        Flux::toast(variant: 'success', text: __('Uploaded CV removed. Switched to built-in Resume page.'));
    }

    public function saveBillingSettings(SiteSettings $settings): void
    {
        $validated = $this->validate([
            'businessName' => ['required', 'string', 'max:160'],
            'billingEmail' => ['required', 'email', 'max:255'],
            'businessAddress' => ['nullable', 'string', 'max:300'],
            'taxId' => ['nullable', 'string', 'max:80'],
            'defaultCurrency' => ['required', 'in:USD,BDT,EUR,GBP'],
            'taxRatePercent' => ['required', 'numeric', 'min:0', 'max:50'],
            'invoiceFooter' => ['nullable', 'string', 'max:500'],
        ]);

        $taxBps = (int) round(((float) $validated['taxRatePercent']) * 100);

        $settings->setMany([
            'commerce.business_name' => $validated['businessName'],
            'commerce.billing_email' => $validated['billingEmail'],
            'commerce.business_address' => $validated['businessAddress'] ?: null,
            'commerce.tax_id' => $validated['taxId'] ?: null,
            'commerce.currency' => strtoupper($validated['defaultCurrency']),
            'commerce.tax_rate_bps' => (string) $taxBps,
            'commerce.invoice_footer' => $validated['invoiceFooter'] ?: null,
        ], 'commerce', auth()->id());

        Flux::toast(variant: 'success', text: __('Invoice & billing defaults saved.'));
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Admin Console"
        title="Platform & Portfolio Settings"
        description="Configure brand identity, hiring availability, CV upload/link delivery, and invoice billing defaults."
        :breadcrumbs="[['label' => 'Admin Console', 'href' => route('admin.dashboard')], ['label' => 'Settings']]"
    >
        <x-slot:actions>
            <a href="{{ route('admin.payments') }}" wire:navigate class="sui-focus rounded-md border border-sui-hairline bg-sui-surface px-3.5 py-2 text-xs font-medium text-sui-ink">
                {{ __('Payment gateways →') }}
            </a>
        </x-slot:actions>
    </x-app.ui.header>

    <x-app.ui.body max="prose">
        {{-- 1. Brand & Portfolio --}}
        <form wire:submit="savePortfolioAndBrand">
            <x-app.ui.section title="Brand & Recruiter Availability" icon="identification">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="brand-name" class="sui-label">{{ __('Platform / Brand Name') }}</label>
                        <input id="brand-name" type="text" wire:model="brandName" class="sui-control mt-1.5 w-full" />
                        @error('brandName') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="brand-mark" class="sui-label">{{ __('Short Header Wordmark') }}</label>
                        <input id="brand-mark" type="text" wire:model="brandMark" class="sui-control mt-1.5 w-full font-mono text-xs" />
                    </div>

                    <div>
                        <label for="portfolio-name" class="sui-label">{{ __('Engineer Name') }}</label>
                        <input id="portfolio-name" type="text" wire:model="portfolioName" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div>
                        <label for="portfolio-role" class="sui-label">{{ __('Role / Title') }}</label>
                        <input id="portfolio-role" type="text" wire:model="portfolioRole" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div>
                        <label for="avail-status" class="sui-label">{{ __('Availability Status') }}</label>
                        <select id="avail-status" wire:model="availabilityStatus" class="sui-control mt-1.5 w-full">
                            @foreach (AvailabilityStatus::cases() as $st)
                                <option value="{{ $st->value }}">{{ $st->badgeLabel() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="work-pref" class="sui-label">{{ __('Work Preference') }}</label>
                        <input id="work-pref" type="text" wire:model="workPreference" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="avail-text" class="sui-label">{{ __('Headline Availability Message') }}</label>
                        <input id="avail-text" type="text" wire:model="availabilityText" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div>
                        <label for="portfolio-loc" class="sui-label">{{ __('Location') }}</label>
                        <input id="portfolio-loc" type="text" wire:model="portfolioLocation" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div>
                        <label for="portfolio-tz" class="sui-label">{{ __('Timezone') }}</label>
                        <input id="portfolio-tz" type="text" wire:model="timezone" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="response-sla" class="sui-label">{{ __('Expected Response Time') }}</label>
                        <input id="response-sla" type="text" wire:model="responseSla" class="sui-control mt-1.5 w-full" />
                    </div>
                </div>

                <div class="mt-5 flex justify-end">
                    <button type="submit" class="sui-focus rounded-md bg-sui-accent px-4 py-2 text-xs font-semibold text-sui-ink-on-accent">
                        {{ __('Save brand & availability') }}
                    </button>
                </div>
            </x-app.ui.section>
        </form>

        {{-- 2. CV / Resume Manager --}}
        <form wire:submit="saveCvSettings">
            <x-app.ui.section
                title="CV & Resume Delivery"
                description="Control how recruiters download or view your CV across Home, About, Blog, and /resume."
                icon="document-arrow-down"
            >
                <div class="space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-sui-hairline bg-sui-well p-3.5 text-xs">
                        <span class="text-sui-body">
                            {{ __('Current mode:') }} <strong class="font-mono text-sui-ink">{{ strtoupper($cvMode) }}</strong>
                            @if ($hasUploadedCv)
                                &middot; {{ __('File:') }} <span class="font-mono text-sui-ink">{{ $cvFileName }}</span>
                            @endif
                        </span>
                        <span class="font-mono text-2xs text-sui-muted">{{ __('Total CV downloads:') }} <strong class="text-sui-ink">{{ $cvDownloadsCount }}</strong></span>
                    </div>

                    <div>
                        <label for="cv-mode" class="sui-label">{{ __('CV Button Mode') }}</label>
                        <select id="cv-mode" wire:model.live="cvMode" class="sui-control mt-1.5 w-full">
                            <option value="resume">{{ __('Built-in ATS / Print Resume Page (/resume)') }}</option>
                            <option value="uploaded">{{ __('Direct PDF Download (Uploaded PDF file)') }}</option>
                            <option value="external">{{ __('External Hosted CV Link (Google Drive / Notion / URL)') }}</option>
                            <option value="hidden">{{ __('Hide CV button') }}</option>
                        </select>
                    </div>

                    @if ($cvMode === 'uploaded')
                        <div>
                            <label for="cv-pdf" class="sui-label">{{ __('Upload PDF CV (max 10 MB)') }}</label>
                            <input id="cv-pdf" type="file" accept="application/pdf" wire:model="cvFile" class="mt-1.5 block w-full text-xs text-sui-body" />
                            @error('cvFile') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror

                            @if ($hasUploadedCv)
                                <div class="mt-3 flex flex-wrap items-center gap-3">
                                    <a href="{{ route('cv.download') }}" class="font-mono text-xs text-signal-600 hover:underline dark:text-signal-400">
                                        {{ __('Test PDF download') }}
                                    </a>
                                    <button type="button" wire:click="removeUploadedCv" class="font-mono text-xs text-red-500 hover:underline">
                                        {{ __('Remove uploaded PDF') }}
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($cvMode === 'external')
                        <div>
                            <label for="cv-url" class="sui-label">{{ __('External CV URL (https://...)') }}</label>
                            <input id="cv-url" type="url" wire:model="cvExternalUrl" placeholder="https://drive.google.com/file/d/..." class="sui-control mt-1.5 w-full" />
                            @error('cvExternalUrl') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>

                <div class="mt-5 flex justify-end">
                    <button type="submit" class="sui-focus rounded-md bg-sui-accent px-4 py-2 text-xs font-semibold text-sui-ink-on-accent">
                        {{ __('Save CV settings') }}
                    </button>
                </div>
            </x-app.ui.section>
        </form>

        {{-- 3. Invoice & Billing Defaults --}}
        <form wire:submit="saveBillingSettings">
            <x-app.ui.section
                title="Invoice & Tax Configuration"
                description="Frozen onto every newly issued customer invoice (INV-YYYY-NNNNN)."
                icon="receipt-percent"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="biz-name" class="sui-label">{{ __('Legal Business / Issuer Name') }}</label>
                        <input id="biz-name" type="text" wire:model="businessName" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div>
                        <label for="biz-email" class="sui-label">{{ __('Billing Contact Email') }}</label>
                        <input id="biz-email" type="email" wire:model="billingEmail" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="biz-addr" class="sui-label">{{ __('Business Address') }}</label>
                        <input id="biz-addr" type="text" wire:model="businessAddress" class="sui-control mt-1.5 w-full" />
                    </div>

                    <div>
                        <label for="biz-tax-id" class="sui-label">{{ __('Tax / VAT Registration ID (optional)') }}</label>
                        <input id="biz-tax-id" type="text" wire:model="taxId" placeholder="BIN / VAT / EIN" class="sui-control mt-1.5 w-full font-mono text-xs" />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="def-curr" class="sui-label">{{ __('Currency') }}</label>
                            <select id="def-curr" wire:model="defaultCurrency" class="sui-control mt-1.5 w-full font-mono">
                                <option value="USD">USD</option>
                                <option value="BDT">BDT</option>
                                <option value="EUR">EUR</option>
                                <option value="GBP">GBP</option>
                            </select>
                        </div>
                        <div>
                            <label for="tax-pct" class="sui-label">{{ __('Tax rate (%)') }}</label>
                            <input id="tax-pct" type="number" step="0.01" min="0" max="50" wire:model="taxRatePercent" class="sui-control mt-1.5 w-full font-mono" />
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="inv-footer" class="sui-label">{{ __('Invoice Footer Note') }}</label>
                        <textarea id="inv-footer" rows="2" wire:model="invoiceFooter" class="sui-control mt-1.5 w-full text-xs"></textarea>
                    </div>
                </div>

                <div class="mt-5 flex justify-end">
                    <button type="submit" class="sui-focus rounded-md bg-sui-accent px-4 py-2 text-xs font-semibold text-sui-ink-on-accent">
                        {{ __('Save invoice settings') }}
                    </button>
                </div>
            </x-app.ui.section>
        </form>
    </x-app.ui.body>
</div>
