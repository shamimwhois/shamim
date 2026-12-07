<?php

namespace App\Http\Controllers\Payments;

use App\Actions\Commerce\ProcessPaymentWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $driver,
        ProcessPaymentWebhook $processor,
    ): JsonResponse {
        $outcome = $processor->handle($request, $driver);

        if ($outcome->httpStatus >= 400) {
            return response()->json([
                'error' => $outcome->message ?? 'Webhook rejected.',
                'status' => $outcome->status,
            ], $outcome->httpStatus);
        }

        $payload = array_filter([
            'status' => $outcome->status,
            'event_id' => $outcome->eventId,
            'action' => $outcome->action,
        ], fn (mixed $v): bool => $v !== null);

        if ($driver === 'binance') {
            $payload['returnCode'] = 'SUCCESS';
            $payload['returnMessage'] = null;
        }

        return response()->json($payload, $outcome->httpStatus);
    }
}
