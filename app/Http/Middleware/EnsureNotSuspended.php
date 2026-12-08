<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks suspended user accounts immediately across both stateful web sessions
 * and stateless Sanctum Bearer tokens.
 */
class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user() ?? $request->user('sanctum');

        if ($user !== null && $user->isSuspended()) {
            /** @var object|null $currentToken */
            $currentToken = $user->currentAccessToken();
            if ($currentToken !== null && method_exists($currentToken, 'delete')) {
                $currentToken->delete();
            }

            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'This account has been suspended. Please contact the administrator.',
                ], 403);
            }

            return redirect()->route('login');
        }

        return $next($request);
    }
}
