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
    /** @var list<string> */
    public const array LAYOUT_PRESETS = [
        'patch-bay-studio',
        'visual-hero-showcase',
        'blueprint-architect',
        'bento-command',
    ];

    /** @var list<string> */
    public const array THEME_PRESETS = [
        'autonomous-emerald',
        'whaleforge-ocean',
        'neural-violet',
        'command-amber',
        'sentinel-crimson',
        'monochrome-studio',
    ];

    /** @var list<string> */
    public const array RADIUS_PRESETS = [
        'sharp',
        'balanced',
        'soft',
    ];

    /** @var list<string> */
    public const array SECTION_KEYS = [
        'show_patch_bay',
        'show_ai_brain_explainer',
        'show_why_hire',
        'show_impact_blueprint',
        'show_standards',
        'show_projects',
        'show_ecosystem',
        'show_capabilities',
        'show_packages',
        'show_articles',
        'show_reviews',
        'show_faq',
        'show_hire_form',
    ];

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
        return (string) ($this->get('brand.name') ?? config('app.name', 'ShamimStack'));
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

        if (
            $path === null
            || ! str_starts_with($path, 'cv/')
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_contains($path, "\0")
        ) {
            return false;
        }

        return Storage::disk('local')->exists($path);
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
            'email' => (string) ($this->get('commerce.billing_email') ?? str_replace('mailto:', '', (string) config('portfolio.author.links.email.url', 'hello@shamimstack.com'))),
            'address' => (string) ($this->get('commerce.business_address') ?? (string) config('portfolio.author.location', 'Dhaka, Bangladesh')),
            'tax_id' => (string) ($this->get('commerce.tax_id') ?? ''),
            'footer_note' => (string) ($this->get('commerce.invoice_footer') ?? 'Thank you for your business. Digital product licenses and downloads are permanently accessible in your account library.'),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Website Builder & Theme Manager Presets
    |--------------------------------------------------------------------------
    */

    /**
     * Validate whether a hero image reference is a safe local asset path or HTTPS URL.
     */
    public static function isSafeHeroImageUrl(string $value): bool
    {
        $trimmed = trim($value);

        if ($trimmed === '' || strlen($trimmed) > 500) {
            return false;
        }

        if (str_starts_with($trimmed, '/')) {
            if (str_starts_with($trimmed, '//') || str_contains($trimmed, '..') || str_contains($trimmed, '\\')) {
                return false;
            }

            return (bool) preg_match('#^/[A-Za-z0-9/_\.\-]+$#', $trimmed);
        }

        if (! filter_var($trimmed, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        $host = parse_url($trimmed, PHP_URL_HOST);

        return $scheme === 'https' && is_string($host) && $host !== '';
    }

    /**
     * Database-backed website builder layout preset, theme palette, surface geometry,
     * hero portrait asset, and landing section visibility flags.
     *
     * @return array{
     *     layout_preset: string,
     *     theme_preset: string,
     *     radius: string,
     *     background_grid: string,
     *     hero_image_url: string,
     *     sections: array<string, bool>
     * }
     */
    public function appearanceConfig(): array
    {
        $layout = (string) ($this->get('appearance.layout_preset') ?? 'patch-bay-studio');
        if (! in_array($layout, self::LAYOUT_PRESETS, true)) {
            $layout = 'patch-bay-studio';
        }

        $themePreset = (string) ($this->get('appearance.theme_preset') ?? 'autonomous-emerald');
        if (! in_array($themePreset, self::THEME_PRESETS, true)) {
            $themePreset = 'autonomous-emerald';
        }

        $radius = (string) ($this->get('appearance.radius') ?? 'balanced');
        if (! in_array($radius, self::RADIUS_PRESETS, true)) {
            $radius = 'balanced';
        }

        $grid = (string) ($this->get('appearance.background_grid') ?? 'on');
        if (! in_array($grid, ['on', 'off'], true)) {
            $grid = 'on';
        }

        $rawHeroImage = (string) ($this->get('appearance.hero_image_url') ?? '/images/darkmode.webp');
        $heroImage = self::isSafeHeroImageUrl($rawHeroImage) ? $rawHeroImage : '/images/darkmode.webp';

        $sections = [];
        $rawSections = $this->get('appearance.sections');
        $decoded = is_string($rawSections) ? json_decode($rawSections, true) : null;

        foreach (self::SECTION_KEYS as $key) {
            $sections[$key] = is_array($decoded) && array_key_exists($key, $decoded)
                ? (bool) $decoded[$key]
                : true;
        }

        return [
            'layout_preset' => $layout,
            'theme_preset' => $themePreset,
            'radius' => $radius,
            'background_grid' => $grid,
            'hero_image_url' => $heroImage,
            'sections' => $sections,
        ];
    }

    /**
     * Global public announcement / flash banner controlled from Admin Settings.
     *
     * @return array{enabled: bool, text: string, cta_label: string, cta_url: string, tone: string}
     */
    public function announcementConfig(): array
    {
        $enabled = $this->get('announcement.enabled') === '1';
        $text = (string) ($this->get('announcement.text') ?? '');
        $ctaLabel = (string) ($this->get('announcement.cta_label') ?? '');
        $rawUrl = (string) ($this->get('announcement.cta_url') ?? '');
        $ctaUrl = $rawUrl !== '' && self::isSafeHeroImageUrl($rawUrl) ? $rawUrl : '';
        $tone = (string) ($this->get('announcement.tone') ?? 'accent');

        if (! in_array($tone, ['accent', 'amber', 'neutral'], true)) {
            $tone = 'accent';
        }

        return [
            'enabled' => $enabled && trim($text) !== '',
            'text' => $text,
            'cta_label' => $ctaLabel,
            'cta_url' => $ctaUrl,
            'tone' => $tone,
        ];
    }
}
