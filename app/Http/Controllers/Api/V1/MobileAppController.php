<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MobileDevice;
use App\Models\User;
use App\Services\AutomationSettings;
use App\Services\CustomerReviewService;
use App\Services\MobileReleaseService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Native Mobile App (Android / iOS) bootstrap configuration & device registration controller.
 */
class MobileAppController extends Controller
{
    public function config(
        SiteSettings $settings,
        AutomationSettings $automation,
        PaymentGatewayManager $gateways,
        CustomerReviewService $reviews,
        MobileReleaseService $releases,
    ): JsonResponse {
        $appearance = $settings->appearanceConfig();
        $reviewSummary = $reviews->summary();
        $enabledGateways = $gateways->availableForCurrency($settings->defaultCurrency());
        $releaseCatalog = $releases->catalog();

        return response()->json([
            'app' => [
                'name' => $settings->brandName(),
                'brand_mark' => $settings->brandMark(),
                'site_url' => 'https://www.shamimstack.com',
                'api_base_url' => 'https://www.shamimstack.com/api/v1',
                'api_version' => 'v1',
                'server_version' => '4.4.0',
                'min_supported_version' => '1.0.0',
                'latest_version' => $releaseCatalog['latest']['version'],
                'latest_tag' => $releaseCatalog['latest']['tag'],
                'apk_download_url' => url($releaseCatalog['latest']['direct_download_url']),
                'github_releases_url' => $releaseCatalog['github_releases_url'],
                'privacy_policy_url' => 'https://www.shamimstack.com/privacy',
                'assetlinks_url' => 'https://www.shamimstack.com/.well-known/assetlinks.json',
                'signing_cert_sha256' => 'F1:13:DA:A4:5A:AA:91:49:19:5F:EE:1F:A3:52:26:9E:EE:09:5A:10:1C:ED:79:BA:86:F4:4E:04:6E:E5:AB:18',
                'currency' => $settings->defaultCurrency(),
            ],
            'endpoints' => [
                'health' => 'https://www.shamimstack.com/api/v1/health',
                'auth_login' => 'https://www.shamimstack.com/api/v1/auth/login',
                'portfolio' => 'https://www.shamimstack.com/api/v1/portfolio',
                'assistant' => 'https://www.shamimstack.com/api/v1/assistant/conversations',
                'notifications' => 'https://www.shamimstack.com/api/v1/notifications',
                'mobile_release' => 'https://www.shamimstack.com/api/v1/mobile/release',
                'telegram_webhook' => 'https://www.shamimstack.com/webhooks/telegram',
                'mcp' => 'https://www.shamimstack.com/api/v1/mcp',
            ],
            'theme' => [
                'preset' => $appearance['theme_preset'],
                'radius' => $appearance['radius'],
                'layout_preset' => $appearance['layout_preset'],
            ],
            'features' => [
                'ai_ready' => $automation->isAiReady(),
                'telegram_ready' => $automation->isTelegramReady(),
                'enabled_gateways_count' => $enabledGateways->count(),
                'enabled_gateway_drivers' => $enabledGateways->pluck('driver')->values()->all(),
                'reviews_average' => $reviewSummary['average_rating'],
                'reviews_count' => $reviewSummary['total_reviews'],
            ],
        ]);
    }

    public function release(MobileReleaseService $releases): JsonResponse
    {
        return response()->json($releases->catalog());
    }

    public function downloadAndroid(Request $request, MobileReleaseService $releases): RedirectResponse
    {
        $requestedVersion = is_string($request->query('version')) ? $request->query('version') : null;
        $target = $releases->resolveVerifiedDownloadTarget($requestedVersion);

        return redirect()->away($target);
    }

    public function devices(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $devices = MobileDevice::query()
            ->where('user_id', $user->id)
            ->latest('last_seen_at')
            ->limit(20)
            ->get()
            ->map(static fn (MobileDevice $d): array => [
                'id' => $d->id,
                'platform' => $d->platform,
                'device_name' => $d->device_name,
                'app_version' => $d->app_version,
                'has_push_token' => $d->push_token_hash !== null,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                'created_at' => $d->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json(['devices' => $devices]);
    }

    public function registerDevice(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{platform: string, device_name: string, app_version?: string|null, push_token?: string|null} $validated */
        $validated = $request->validate([
            'platform' => ['required', 'string', Rule::in(['android', 'ios'])],
            'device_name' => ['required', 'string', 'min:2', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'push_token' => ['nullable', 'string', 'max:512'],
        ]);

        $token = isset($validated['push_token']) && trim($validated['push_token']) !== ''
            ? trim($validated['push_token'])
            : null;
        $tokenHash = $token !== null ? hash('sha256', $token) : null;

        $device = $tokenHash !== null
            ? MobileDevice::query()->where('user_id', $user->id)->where('push_token_hash', $tokenHash)->first()
            : MobileDevice::query()->where('user_id', $user->id)->where('platform', $validated['platform'])->where('device_name', trim($validated['device_name']))->first();

        if ($device === null) {
            $device = new MobileDevice;
            $device->user_id = $user->id;
        }

        $device->platform = $validated['platform'];
        $device->device_name = trim(strip_tags($validated['device_name']));
        $device->app_version = isset($validated['app_version']) && trim($validated['app_version']) !== ''
            ? trim($validated['app_version'])
            : '1.0.0';
        $device->push_token = $token;
        $device->push_token_hash = $tokenHash;
        $device->last_seen_at = now()->toImmutable();
        $device->save();

        return response()->json([
            'message' => 'Mobile device registered.',
            'device' => [
                'id' => $device->id,
                'platform' => $device->platform,
                'device_name' => $device->device_name,
                'app_version' => $device->app_version,
                'has_push_token' => $device->push_token_hash !== null,
                'last_seen_at' => $device->last_seen_at->toIso8601String(),
            ],
        ], 201);
    }

    public function unregisterDevice(Request $request, MobileDevice $device): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($device->user_id !== $user->id) {
            return response()->json(['message' => 'Device not found.'], 404);
        }

        $device->delete();

        return response()->json(['message' => 'Mobile device removed.']);
    }
}
