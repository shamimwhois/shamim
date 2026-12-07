<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AvailabilityStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SiteSettings;
use App\Support\ContentCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function show(SiteSettings $settings): JsonResponse
    {
        $billing = $settings->invoiceBillingProfile();

        return response()->json([
            'settings' => [
                'brand_name' => $settings->brandName(),
                'brand_mark' => $settings->brandMark(),
                'availability_status' => $settings->availabilityStatus()->value,
                'availability_text' => $settings->availabilityText(),
                'work_preference' => $settings->workPreference(),
                'timezone' => $settings->timezone(),
                'response_sla' => $settings->responseSla(),
                'cv_mode' => $settings->cvMode(),
                'cv_external_url' => $settings->cvExternalUrl(),
                'cv_file_name' => $settings->cvFileName(),
                'has_uploaded_cv' => $settings->hasUploadedCv(),
                'cv_downloads_count' => $settings->cvDownloadsCount(),
                'cv_action' => $settings->cvAction(),
                'currency' => $settings->defaultCurrency(),
                'tax_rate_bps' => $settings->taxRateBps(),
                'business_name' => $billing['business_name'],
                'billing_email' => $billing['email'],
                'business_address' => $billing['address'],
                'tax_id' => $billing['tax_id'],
                'invoice_footer' => $billing['footer_note'],
                'appearance' => $settings->appearanceConfig(),
                'announcement' => $settings->announcementConfig(),
            ],
        ]);
    }

    public function update(Request $request, SiteSettings $settings, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'brand_name' => ['required', 'string', 'min:2', 'max:120'],
            'brand_mark' => ['required', 'string', 'min:2', 'max:40'],
            'availability_status' => ['required', Rule::enum(AvailabilityStatus::class)],
            'availability_text' => ['required', 'string', 'min:3', 'max:160'],
            'work_preference' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'string', 'max:80'],
            'response_sla' => ['required', 'string', 'max:100'],
            'cv_mode' => ['required', Rule::in(['uploaded', 'external', 'resume', 'hidden'])],
            'cv_external_url' => ['nullable', 'url:https', 'max:500'],
            'currency' => ['required', Rule::in(['USD', 'BDT', 'EUR', 'GBP'])],
            'tax_rate_bps' => ['required', 'integer', 'min:0', 'max:5000'],
            'business_name' => ['required', 'string', 'max:160'],
            'billing_email' => ['required', 'email:rfc', 'max:255'],
            'business_address' => ['nullable', 'string', 'max:300'],
            'tax_id' => ['nullable', 'string', 'max:80'],
            'invoice_footer' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['cv_mode'] === 'external' && empty($validated['cv_external_url'])) {
            throw ValidationException::withMessages([
                'cv_external_url' => ['Provide an external HTTPS link when CV mode is set to External URL.'],
            ]);
        }

        if ($validated['cv_mode'] === 'uploaded' && ! $settings->hasUploadedCv()) {
            throw ValidationException::withMessages([
                'cv_mode' => ['Upload a PDF CV first before activating Uploaded PDF mode.'],
            ]);
        }

        $settings->setMany([
            'brand.name' => (string) $validated['brand_name'],
            'brand.short_name' => (string) $validated['brand_mark'],
            'portfolio.availability_status' => (string) $validated['availability_status'],
            'portfolio.availability_text' => (string) $validated['availability_text'],
            'portfolio.work_preference' => (string) $validated['work_preference'],
            'portfolio.timezone' => (string) $validated['timezone'],
            'portfolio.response_sla' => (string) $validated['response_sla'],
        ], 'portfolio', $actor->id);

        $settings->setMany([
            'cv.mode' => (string) $validated['cv_mode'],
            'cv.external_url' => is_string($validated['cv_external_url'] ?? null) ? $validated['cv_external_url'] : null,
        ], 'cv', $actor->id);

        $settings->setMany([
            'commerce.currency' => strtoupper((string) $validated['currency']),
            'commerce.tax_rate_bps' => (string) ((int) $validated['tax_rate_bps']),
            'commerce.business_name' => (string) $validated['business_name'],
            'commerce.billing_email' => (string) $validated['billing_email'],
            'commerce.business_address' => is_string($validated['business_address'] ?? null) ? $validated['business_address'] : '',
            'commerce.tax_id' => is_string($validated['tax_id'] ?? null) ? $validated['tax_id'] : '',
            'commerce.invoice_footer' => is_string($validated['invoice_footer'] ?? null) ? $validated['invoice_footer'] : '',
        ], 'commerce', $actor->id);

        $audit->record($actor, 'settings.updated', 'SiteSettings', 'global', null, [
            'brand_name' => $validated['brand_name'],
            'cv_mode' => $validated['cv_mode'],
            'currency' => strtoupper((string) $validated['currency']),
        ], $request);

        return response()->json([
            'message' => 'Platform and portfolio settings saved.',
            'cv_action' => $settings->cvAction(),
        ]);
    }

    public function updateAppearance(Request $request, SiteSettings $settings, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<string, mixed> $rules */
        $rules = [
            'layout_preset' => ['required', 'string', Rule::in(SiteSettings::LAYOUT_PRESETS)],
            'theme_preset' => ['required', 'string', Rule::in(SiteSettings::THEME_PRESETS)],
            'radius' => ['required', 'string', Rule::in(SiteSettings::RADIUS_PRESETS)],
            'background_grid' => ['required', 'string', Rule::in(['on', 'off'])],
            'hero_image_url' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, callable $fail): void {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }

                    if (! SiteSettings::isSafeHeroImageUrl((string) $value)) {
                        $fail('Hero image must be a safe local path (e.g. /images/darkmode.webp) or an HTTPS image URL.');
                    }
                },
            ],
            'sections' => ['required', 'array'],
        ];

        foreach (SiteSettings::SECTION_KEYS as $key) {
            $rules["sections.{$key}"] = ['required', 'boolean'];
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validate($rules);

        $heroImageUrl = is_string($validated['hero_image_url'] ?? null) && trim($validated['hero_image_url']) !== ''
            ? trim($validated['hero_image_url'])
            : '/images/darkmode.webp';

        /** @var array<string, mixed> $rawSections */
        $rawSections = $validated['sections'];
        $cleanSections = [];
        foreach (SiteSettings::SECTION_KEYS as $key) {
            $cleanSections[$key] = (bool) ($rawSections[$key] ?? true);
        }

        $settings->setMany([
            'appearance.layout_preset' => (string) $validated['layout_preset'],
            'appearance.theme_preset' => (string) $validated['theme_preset'],
            'appearance.radius' => (string) $validated['radius'],
            'appearance.background_grid' => (string) $validated['background_grid'],
            'appearance.hero_image_url' => $heroImageUrl,
            'appearance.sections' => json_encode($cleanSections, JSON_THROW_ON_ERROR),
        ], 'appearance', $actor->id);

        $appearance = $settings->appearanceConfig();

        $audit->record($actor, 'settings.appearance_updated', 'SiteSettings', 'appearance', null, [
            'layout_preset' => $appearance['layout_preset'],
            'theme_preset' => $appearance['theme_preset'],
            'radius' => $appearance['radius'],
            'background_grid' => $appearance['background_grid'],
        ], $request);

        return response()->json([
            'message' => 'Website layout & theme builder preset saved.',
            'appearance' => $appearance,
        ]);
    }

    public function updateAnnouncement(Request $request, SiteSettings $settings, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'text' => ['nullable', 'string', 'max:220'],
            'cta_label' => ['nullable', 'string', 'max:60'],
            'cta_url' => [
                'nullable',
                'string',
                'max:300',
                function (string $attribute, mixed $value, callable $fail): void {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }
                    if (! SiteSettings::isSafeHeroImageUrl((string) $value)) {
                        $fail('CTA URL must be a safe relative path (e.g. /marketplace) or an HTTPS link.');
                    }
                },
            ],
            'tone' => ['required', 'string', Rule::in(['accent', 'amber', 'neutral'])],
        ]);

        if ((bool) $validated['enabled'] && trim((string) ($validated['text'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'text' => ['Enter an announcement message before enabling the top banner.'],
            ]);
        }

        $settings->setMany([
            'announcement.enabled' => (bool) $validated['enabled'] ? '1' : '0',
            'announcement.text' => trim((string) ($validated['text'] ?? '')),
            'announcement.cta_label' => trim((string) ($validated['cta_label'] ?? '')),
            'announcement.cta_url' => trim((string) ($validated['cta_url'] ?? '')),
            'announcement.tone' => (string) $validated['tone'],
        ], 'announcement', $actor->id);

        $announcement = $settings->announcementConfig();

        $audit->record($actor, 'settings.announcement_updated', 'SiteSettings', 'announcement', null, [
            'enabled' => $announcement['enabled'],
            'tone' => $announcement['tone'],
        ], $request);

        return response()->json([
            'message' => $announcement['enabled'] ? 'Public announcement banner published.' : 'Public announcement banner disabled.',
            'announcement' => $announcement,
        ]);
    }

    public function diagnostics(Request $request): JsonResponse
    {
        $basePath = base_path();
        $appUrl = rtrim((string) config('app.url', $request->getSchemeAndHttpHost()), '/');

        return response()->json([
            'runtime' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'environment' => app()->environment(),
                'app_debug' => (bool) config('app.debug'),
                'timezone' => (string) config('app.timezone', 'UTC'),
                'database_driver' => (string) config('database.default'),
                'cache_store' => (string) config('cache.default'),
                'queue_connection' => (string) config('queue.default'),
                'session_driver' => (string) config('session.driver'),
                'storage_writable' => is_writable(storage_path('app')),
                'cache_version' => ContentCache::version(),
            ],
            'cron_jobs' => [
                'hosting' => [
                    [
                        'label' => 'Laravel Master Scheduler (Every Minute)',
                        'schedule' => '* * * * *',
                        'command' => "cd {$basePath} && php artisan schedule:run >> /dev/null 2>&1",
                    ],
                    [
                        'label' => 'Queue Worker Daemon (Payments, Mail, AI)',
                        'schedule' => 'Supervisor / Always-On',
                        'command' => "cd {$basePath} && php artisan queue:work --tries=3 --timeout=90 --sleep=3",
                    ],
                    [
                        'label' => 'Stale Pending Orders Expiration',
                        'schedule' => 'Hourly (via Scheduler)',
                        'command' => "cd {$basePath} && php artisan orders:expire-stale",
                    ],
                ],
                'webhooks' => [
                    [
                        'label' => 'Public Health Check Endpoint',
                        'url' => "{$appUrl}/api/v1/health",
                    ],
                    [
                        'label' => 'Telegram Bot Two-Way Webhook',
                        'url' => "{$appUrl}/webhooks/telegram",
                    ],
                    [
                        'label' => 'Stripe Payment Webhook',
                        'url' => "{$appUrl}/webhooks/payments/stripe",
                    ],
                ],
            ],
        ]);
    }

    public function uploadCv(Request $request, SiteSettings $settings, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $request->validate([
            'cv_pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $file = $request->file('cv_pdf');

        if (! $file instanceof UploadedFile) {
            return response()->json(['message' => 'No PDF file uploaded.'], 422);
        }

        $header = @file_get_contents($file->getRealPath(), false, null, 0, 5);
        if (! is_string($header) || $header !== '%PDF-') {
            throw ValidationException::withMessages([
                'cv_pdf' => ['The uploaded file must be a genuine PDF document (%PDF- header required).'],
            ]);
        }

        $oldPath = $settings->cvFilePath();
        if ($oldPath !== null && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        $storedPath = $file->store('cv', 'local');

        if (! is_string($storedPath)) {
            return response()->json(['message' => 'Failed to store uploaded PDF.'], 500);
        }

        $settings->setMany([
            'cv.file_path' => $storedPath,
            'cv.file_name' => $file->getClientOriginalName(),
            'cv.mode' => 'uploaded',
        ], 'cv', $actor->id);

        $audit->record($actor, 'settings.cv_uploaded', 'SiteSettings', 'cv', null, [
            'file_name' => $file->getClientOriginalName(),
        ], $request);

        return response()->json([
            'message' => 'CV PDF uploaded and set as active download.',
            'cv_file_name' => $settings->cvFileName(),
            'cv_action' => $settings->cvAction(),
        ], 201);
    }

    public function deleteCv(Request $request, SiteSettings $settings, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $oldPath = $settings->cvFilePath();
        if ($oldPath !== null && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        $settings->setMany([
            'cv.file_path' => null,
            'cv.mode' => 'resume',
        ], 'cv', $actor->id);

        $audit->record($actor, 'settings.cv_deleted', 'SiteSettings', 'cv', null, null, $request);

        return response()->json([
            'message' => 'Uploaded CV removed; reverted to web Resume mode.',
            'cv_action' => $settings->cvAction(),
        ]);
    }

    public function flushCache(Request $request, SiteSettings $settings, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $flushContent = $request->has('content_cache') ? $request->boolean('content_cache') : true;
        $flushOg = $request->has('og_cache') ? $request->boolean('og_cache') : true;
        $flushViews = $request->has('compiled_views') ? $request->boolean('compiled_views') : false;

        $flushed = [];

        if ($flushContent) {
            ContentCache::flush();
            $settings->forgetMemo();
            $flushed[] = 'content_cache';
        }

        if ($flushOg && Storage::disk('local')->exists('og-cache')) {
            Storage::disk('local')->deleteDirectory('og-cache');
            $flushed[] = 'og_cache';
        } elseif ($flushOg) {
            $flushed[] = 'og_cache';
        }

        if ($flushViews) {
            Artisan::call('view:clear');
            $flushed[] = 'compiled_views';
        }

        $audit->record($actor, 'system.cache_flushed', 'ContentCache', (string) ContentCache::version(), null, [
            'version' => ContentCache::version(),
            'targets' => $flushed,
        ], $request);

        return response()->json([
            'message' => 'Selected caches flushed cleanly ('.implode(', ', $flushed ?: ['none']).').',
            'cache_version' => ContentCache::version(),
            'flushed' => $flushed,
        ]);
    }
}
