<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentGatewayController extends Controller
{
    /**
     * Explicit per-driver allowlists preventing arbitrary config key pollution.
     *
     * @var array<string, array{public: list<string>, secret: list<string>}>
     */
    private const ALLOWED_KEYS = [
        'stripe' => [
            'public' => ['publishable_key'],
            'secret' => ['secret_key', 'webhook_secret'],
        ],
        'binance' => [
            'public' => ['merchant_id', 'supported_assets'],
            'secret' => ['api_key', 'api_secret', 'webhook_public_key'],
        ],
        'crypto' => [
            'public' => ['provider_name', 'accepted_coins', 'default_coin'],
            'secret' => ['api_key', 'ipn_secret'],
        ],
        'sslcommerz' => [
            'public' => ['store_id'],
            'secret' => ['store_password'],
        ],
        'bkash' => [
            'public' => ['app_key', 'username'],
            'secret' => ['app_secret', 'password'],
        ],
        'nagad' => [
            'public' => ['merchant_id', 'merchant_number'],
            'secret' => ['merchant_private_key', 'nagad_public_key'],
        ],
        'manual' => [
            'public' => ['account_details', 'instructions'],
            'secret' => [],
        ],
    ];

    public function index(PaymentGatewayManager $manager): JsonResponse
    {
        $gateways = PaymentGateway::query()
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get()
            ->map(fn (PaymentGateway $g): array => ApiPresenter::paymentGatewayAdmin($g, $manager))
            ->values()
            ->all();

        return response()->json(['gateways' => $gateways]);
    }

    public function update(Request $request, string $driver, PaymentGatewayManager $manager, AuditLogger $audit): JsonResponse
    {
        $gateway = PaymentGateway::query()->where('driver', $driver)->first();

        if (! $gateway instanceof PaymentGateway || ! $manager->hasDriver($driver)) {
            return response()->json(['message' => 'Payment gateway not found.'], 404);
        }

        /** @var array{display_name?: string, description?: string|null, is_enabled: bool, mode: string, supported_currencies?: list<string>, public_config?: array<string, mixed>, secret_config?: array<string, string|null>, clear_secrets?: list<string>} $validated */
        $validated = $request->validate([
            'display_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:400'],
            'is_enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in(['live', 'sandbox'])],
            'supported_currencies' => ['sometimes', 'array', 'min:1', 'max:10'],
            'supported_currencies.*' => ['string', 'size:3'],
            'public_config' => ['sometimes', 'array', 'max:10'],
            'public_config.*' => ['nullable', 'string', 'max:2000'],
            'secret_config' => ['sometimes', 'array', 'max:10'],
            'secret_config.*' => ['nullable', 'string', 'max:8000'],
            'clear_secrets' => ['sometimes', 'array', 'max:10'],
            'clear_secrets.*' => ['string', 'max:60'],
        ]);

        $allowedPublic = self::ALLOWED_KEYS[$driver]['public'] ?? [];
        $allowedSecret = self::ALLOWED_KEYS[$driver]['secret'] ?? [];

        if (isset($validated['display_name'])) {
            $gateway->display_name = trim($validated['display_name']);
        }
        if (array_key_exists('description', $validated)) {
            $gateway->description = $validated['description'];
        }
        $gateway->mode = $validated['mode'];

        if (isset($validated['supported_currencies'])) {
            $gateway->supported_currencies = array_map('strtoupper', $validated['supported_currencies']);
        }

        if (isset($validated['public_config'])) {
            $currentPublic = $gateway->public_config ?? [];
            foreach ($validated['public_config'] as $k => $v) {
                if (in_array((string) $k, $allowedPublic, true)) {
                    $currentPublic[(string) $k] = is_string($v) ? trim($v) : null;
                }
            }
            $gateway->public_config = $currentPublic;
        }

        $currentSecrets = $gateway->secret_config ?? [];
        if (isset($validated['clear_secrets'])) {
            foreach ($validated['clear_secrets'] as $keyToClear) {
                if (in_array($keyToClear, $allowedSecret, true)) {
                    unset($currentSecrets[$keyToClear]);
                }
            }
        }
        if (isset($validated['secret_config'])) {
            foreach ($validated['secret_config'] as $k => $v) {
                if (in_array((string) $k, $allowedSecret, true) && is_string($v) && trim($v) !== '') {
                    $currentSecrets[(string) $k] = trim($v);
                }
            }
        }
        $gateway->secret_config = $currentSecrets;

        $errors = $manager->readinessErrors($gateway);

        if ($validated['is_enabled'] && $errors !== []) {
            throw ValidationException::withMessages(['is_enabled' => $errors]);
        }

        $gateway->is_enabled = $validated['is_enabled'];
        if ($errors === []) {
            $gateway->last_verified_at = now()->toImmutable();
        }
        $gateway->save();

        /** @var User|null $actor */
        $actor = $request->user();
        $audit->record($actor, 'gateway.updated', 'PaymentGateway', $gateway->driver, null, [
            'is_enabled' => $gateway->is_enabled,
            'mode' => $gateway->mode,
        ], $request);

        return response()->json([
            'message' => "{$gateway->display_name} configuration saved.",
            'gateway' => ApiPresenter::paymentGatewayAdmin($gateway, $manager),
        ]);
    }
}
