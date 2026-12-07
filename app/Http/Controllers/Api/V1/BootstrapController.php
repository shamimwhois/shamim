<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\User;
use App\Services\AutomationSettings;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\SiteSettings;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'version' => 'v4.0.0',
            'api_version' => 'v1',
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
        ]);
    }

    public function bootstrap(
        Request $request,
        SiteSettings $settings,
        PaymentGatewayManager $gateways,
        AutomationSettings $automation,
    ): JsonResponse {
        /** @var User|null $user */
        $user = $request->user('sanctum') ?? $request->user();
        $cartCount = $user !== null
            ? CartItem::cartCountFor($user->id)
            : 0;

        $currency = $settings->defaultCurrency();
        $enabledGateways = $gateways->availableForCurrency($currency);

        return response()->json([
            'site' => [
                'brand_name' => $settings->brandName(),
                'brand_mark' => $settings->brandMark(),
                'availability_status' => $settings->availabilityStatus()->value,
                'availability_text' => $settings->availabilityText(),
                'work_preference' => $settings->workPreference(),
                'timezone' => $settings->timezone(),
                'response_sla' => $settings->responseSla(),
                'currency' => $currency,
                'cv_action' => $settings->cvAction(),
                'links' => config('portfolio.author.links'),
                'php_version' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
                'appearance' => $settings->appearanceConfig(),
                'announcement' => $settings->announcementConfig(),
            ],
            'user' => $user !== null ? ApiPresenter::user($user, includePermissions: true) : null,
            'cart_count' => $cartCount,
            'enabled_gateways_count' => $enabledGateways->count(),
            'assistant' => $automation->publicCapabilities(),
        ]);
    }
}
