<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Assistant\HandleTelegramWebhook;
use App\Http\Controllers\Controller;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cryptographically secret-verified inbound Telegram Bot webhook receiver.
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        TelegramBotService $telegram,
        HandleTelegramWebhook $handler,
    ): JsonResponse {
        if (! $telegram->verifyWebhookSecret($request)) {
            return response()->json(['message' => 'Invalid webhook secret token.'], 403);
        }

        /** @var array<string, mixed> $payload */
        $payload = $request->all();
        $result = $handler->handle($payload);

        return response()->json(['ok' => true, 'result' => $result]);
    }
}
