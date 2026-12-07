<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\AccountPermission;
use App\Models\User;
use App\Services\Telegram\TelegramMiniAppAuth;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dual zero-trust authenticator for Telegram Admin Mini App API routes:
 * 1. Cryptographically signed `X-Telegram-Init-Data` header bound to Admin Chat ID, OR
 * 2. Authenticated Admin Sanctum/Web session holding `settings:manage` permission.
 */
class AuthenticateTelegramMiniApp
{
    public function __construct(
        private readonly TelegramMiniAppAuth $miniAppAuth,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $initData = trim((string) $request->header('X-Telegram-Init-Data', ''));
        if ($initData !== '') {
            $result = $this->miniAppAuth->validateInitData($initData);
            if (! $result['ok']) {
                return response()->json([
                    'message' => $result['error'] ?? 'Telegram Mini App authentication failed.',
                ], $result['status']);
            }

            $request->attributes->set('telegram_auth_mode', 'telegram_webapp');
            $request->attributes->set('telegram_miniapp_user', $result['user']);

            return $next($request);
        }

        // Browser preview / desktop fallback for authenticated Admin sessions only
        $user = $request->user() ?? Auth::guard('sanctum')->user() ?? Auth::guard('web')->user();
        if ($user instanceof User && ! $user->isSuspended() && $user->hasPermission(AccountPermission::ManageSettings)) {
            $request->attributes->set('telegram_auth_mode', 'admin_session');

            return $next($request);
        }

        return response()->json([
            'message' => 'Open this Mini App inside your authorized Admin Telegram bot or sign in as Administrator.',
        ], $user instanceof User ? 403 : 401);
    }
}
