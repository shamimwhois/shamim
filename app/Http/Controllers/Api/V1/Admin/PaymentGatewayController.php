<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentGatewayController extends Controller
{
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

    public function update(Request $request, string $driver, PaymentGatewayManager $manager): JsonResponse
    {
        $gateway = PaymentGateway::query()->where('driver', $driver)->first();

        if (! $gateway instanceof PaymentGateway || ! $manager->hasDriver($driver)) {
            return response()->json(['message' => 'Payment gateway not found.'], 404);
        }

        /** @var array{display_name?: string, description?: string|null, is_enabled: bool, mode: string, supported_currencies?: list<string>, public_config?: array<string, mixed>, secret_config?: array<string, string|null>} $validated */
        $validated = $request->validate([
            'display_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:400'],
            'is_enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in(['live', 'sandbox'])],
            'supported_currencies' => ['sometimes', 'array', 'min:1'],
            'supported_currencies.*' => ['string', 'size:3'],
            'public_config' => ['sometimes', 'array'],
            'secret_config' => ['sometimes', 'array'],
        ]);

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
                $currentPublic[$k] = is_string($v) ? trim($v) : $v;
            }
            $gateway->public_config = $currentPublic;
        }

        if (isset($validated['secret_config'])) {
            $currentSecrets = $gateway->secret_config ?? [];
            foreach ($validated['secret_config'] as $k => $v) {
                if (is_string($v) && trim($v) !== '') {
                    $currentSecrets[$k] = trim($v);
                }
            }
            $gateway->secret_config = $currentSecrets;
        }

        $errors = $manager->readinessErrors($gateway);

        if ($validated['is_enabled'] && $errors !== []) {
            throw ValidationException::withMessages(['is_enabled' => $errors]);
        }

        $gateway->is_enabled = $validated['is_enabled'];
        if ($errors === []) {
            $gateway->last_verified_at = now()->toImmutable();
        }
        $gateway->save();

        return response()->json([
            'message' => "{$gateway->display_name} configuration saved.",
            'gateway' => ApiPresenter::paymentGatewayAdmin($gateway, $manager),
        ]);
    }
}
