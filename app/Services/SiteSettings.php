<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Models\SiteSetting;
use App\Support\ContentCache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Cached database-backed platform, portfolio, CV, and commerce settings.
 *
 * Falls back transparently to configuration defaults before migrations run or
 * when a setting has never been customized in Admin, ensuring zero-config boot
 * and full compatibility with test config overrides.
 */
class SiteSettings
{
    /**
     * In-request memo to avoid repeated cache lookups within a single HTTP cycle.
     *
     * @var array<string, string|null>|null
     */
    private ?array $memo = null;

    /**
     * Fetch a single setting value with fallback.
     */
    public function get(string $key, ?string $default = null): ?string
    {
        $all = $this->all();

        if (array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '') {
            return $all[$key];
        }

        return $default;
    }

    /**
     * Persist a setting value and invalidate content caches.
     */
    public function set(string $key, ?string $value, string $group = 'general', ?int $updatedBy = null, bool $encrypt = false): void
    {
        $stored = $value;

        if ($encrypt && $stored !== null && $stored !== '') {
            $stored = Crypt::encryptString($stored);
        }

        SiteSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value' => $stored,
                'is_encrypted' => $encrypt,
                'updated_by' => $updatedBy,
            ],
        );

        $this->memo = null;
        ContentCache::flush();
    }

    /**
     * Persist multiple settings in one batch.
     *
     * @param  array<string, string|null>  $values
     */
    public function setMany(array $values, string $group, ?int $updatedBy = null): void
    {
        foreach ($values as $key => $value) {
            SiteSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'group' => $group,
                    'value' => $value,
                    'is_encrypted' => false,
                    'updated_by' => $updatedBy,
                ],
            );
        }

        $this->memo = null;
        ContentCache::flush();
    }

    public function forgetMemo(): void
    {
        $this->memo = null;
    }

    /**
     * Load all non-sensitive settings into a flat key => value map.
     *
     * @return array<string, string|null>
     */
    public function all(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        try {
            /** @var array<string, string|null> $loaded */
            $loaded = ContentCache::flexible('site.settings.all', 300, 1800, function (): array {
                $rows = SiteSetting::query()->get(['key', 'value', 'is_encrypted']);
                $map = [];

                foreach ($rows as $row) {
                    if ($row->is_encrypted && $row->value !== null && $row->value !== '') {
                        try {
                            $map[$row->key] = Crypt::decryptString($row->value);
                        } catch (Throwable) {
                            $map[$row->key] = null;
                        }
                    } else {
                        $map[$row->key] = $row->value;
                    }
                }

                return $map;
            });

            return $this->memo = $loaded;
        } catch (Throwable) {
            return $this->memo = [];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Brand & Portfolio Accessors
    |--------------------------------------------------------------------------
    */

    public function brandName(): string
    {
        return (string) ($this->get('brand.name') ?? config('app.name', 'DevFolio'));
    }

    public function brandMark(): string
    {
        return (string) ($this->get('brand.short_name') ?? config('portfolio.author.short_name', 'shamim'));
    }

    public function availabilityStatus(): AvailabilityStatus
    {
        $raw = $this->get('portfolio.availability_status');

        return AvailabilityStatus::tryFrom((string) $raw) ?? AvailabilityStatus::Open;
    }

    public function availabilityText(): string
    {
        return (string) ($this->get('portfolio.availability_text') ?? $this->availabilityStatus()->label());
    }

    public function workPreference(): string
    {
        return (string) ($this->get('portfolio.work_preference') ?? 'Remote / Hybrid');
    }

    public function timezone(): string
    {
        return (string) ($this->get('portfolio.timezone') ?? 'UTC+6 (Dhaka)');
    }

    public function responseSla(): string
    {
        return (string) ($this->get('portfolio.response_sla') ?? 'Within 1–2 business days');
    }

    /*
    |--------------------------------------------------------------------------
    | CV / Resume Management Accessors
    |--------------------------------------------------------------------------
    */

    /**
     * Active CV delivery mode: `uploaded` | `external` | `resume` | `hidden`.
     */
    public function cvMode(): string
    {
        $default = config('portfolio.cv.mode', 'resume');
        $mode = (string) ($this->get('cv.mode') ?? (is_string($default) ? $default : 'resume'));

        return in_array($mode, ['uploaded', 'external', 'resume', 'hidden'], true) ? $mode : 'resume';
    }

    public function cvFilePath(): ?string
    {
        return $this->get('cv.file_path');
    }

    public function cvFileName(): string
    {
        $default = config('portfolio.cv.file_name', 'Md_Shamim_Hossain_Senior_Laravel_Architect_CV.pdf');

        return (string) ($this->get('cv.file_name') ?? (is_string($default) ? $default : 'Shamim-Hossain-CV.pdf'));
    }

    public function cvExternalUrl(): ?string
    {
        $stored = $this->get('cv.external_url');
        if ($stored !== null) {
            return $stored;
        }

        $default = config('portfolio.cv.external_url');

        return is_string($default) && trim($default) !== '' ? trim($default) : null;
    }

    public function cvDownloadsCount(): int
    {
        $raw = SiteSetting::query()->where('key', 'cv.downloads_count')->value('value');

        return is_numeric($raw) ? (int) $raw : 0;
    }

    public function hasUploadedCv(): bool
    {
        $path = $this->cvFilePath();

        return $path !== null && Storage::disk('local')->exists($path);
    }

    public function incrementCvDownloads(): void
    {
        DB::transaction(function (): void {
            $setting = SiteSetting::query()->where('key', 'cv.downloads_count')->lockForUpdate()->first();

            if ($setting === null) {
                $setting = new SiteSetting;
                $setting->forceFill([
                    'key' => 'cv.downloads_count',
                    'value' => '1',
                    'group' => 'cv',
                    'is_encrypted' => false,
                ])->save();

                return;
            }

            $next = (is_numeric($setting->value) ? (int) $setting->value : 0) + 1;
            $setting->forceFill(['value' => (string) $next])->save();
        });
    }

    /**
     * Resolve the public CTA action for the CV button across portfolio pages.
     *
     * @return array{visible: bool, label: string, url: string, external: bool, mode: string}
     */
    public function cvAction(): array
    {
        $mode = $this->cvMode();

        if ($mode === 'hidden') {
            return ['visible' => false, 'label' => '', 'url' => '', 'external' => false, 'mode' => 'hidden'];
        }

        if ($mode === 'uploaded' && $this->hasUploadedCv()) {
            return [
                'visible' => true,
                'label' => 'Download CV (PDF)',
                'url' => route('cv.download'),
                'external' => false,
                'mode' => 'uploaded',
            ];
        }

        if ($mode === 'external' && filled($this->cvExternalUrl())) {
            return [
                'visible' => true,
                'label' => 'Download CV',
                'url' => route('cv.download'),
                'external' => true,
                'mode' => 'external',
            ];
        }

        return [
            'visible' => true,
            'label' => 'View Resume',
            'url' => route('resume'),
            'external' => false,
            'mode' => 'resume',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Commerce & Invoice Billing Defaults
    |--------------------------------------------------------------------------
    */

    public function defaultCurrency(): string
    {
        return strtoupper((string) ($this->get('commerce.currency') ?? 'USD'));
    }

    /**
     * Default tax rate in basis points (e.g. 500 = 5.00%).
     */
    public function taxRateBps(): int
    {
        return max(0, min(5000, (int) ($this->get('commerce.tax_rate_bps') ?? 0)));
    }

    /**
     * Seller / business legal snapshot frozen onto every issued invoice.
     *
     * @return array{business_name: string, email: string, address: string, tax_id: string, footer_note: string}
     */
    public function invoiceBillingProfile(): array
    {
        return [
            'business_name' => (string) ($this->get('commerce.business_name') ?? $this->brandName()),
            'email' => (string) ($this->get('commerce.billing_email') ?? str_replace('mailto:', '', (string) config('portfolio.author.links.email.url', 'hello@shamimwhois.dev'))),
            'address' => (string) ($this->get('commerce.business_address') ?? (string) config('portfolio.author.location', 'Dhaka, Bangladesh')),
            'tax_id' => (string) ($this->get('commerce.tax_id') ?? ''),
            'footer_note' => (string) ($this->get('commerce.invoice_footer') ?? 'Thank you for your business. Digital product licenses and downloads are permanently accessible in your account library.'),
        ];
    }
}
