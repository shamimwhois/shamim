<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attaches hardened HTTP security headers to every API and SPA response.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY', false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()', false);
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none', false);
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin', false);
        $corp = $request->is('og/*', 'og-image.png') ? 'cross-origin' : 'same-origin';
        $response->headers->set('Cross-Origin-Resource-Policy', $corp, false);

        if (! $response->headers->has('Content-Security-Policy')) {
            $viteHot = ! app()->isProduction() && file_exists(public_path('hot'));
            $scriptSrc = $viteHot
                ? "script-src 'self' 'unsafe-inline' 'unsafe-eval' http://localhost:5173 http://127.0.0.1:5173"
                : "script-src 'self' 'unsafe-inline'";
            $connectSrc = $viteHot
                ? "connect-src 'self' ws: wss: http://localhost:5173 http://127.0.0.1:5173"
                : "connect-src 'self' wss:";

            $response->headers->set(
                'Content-Security-Policy',
                implode('; ', [
                    "default-src 'self'",
                    "base-uri 'self'",
                    "form-action 'self'",
                    "frame-ancestors 'none'",
                    "object-src 'none'",
                    "img-src 'self' data: https:",
                    "font-src 'self' data: https://fonts.bunny.net",
                    "style-src 'self' 'unsafe-inline' https://fonts.bunny.net",
                    $scriptSrc,
                    $connectSrc,
                ]),
            );
        }

        if ($request->isSecure() || app()->isProduction()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains',
                false,
            );
        }

        if ($request->user() !== null && $request->is(
            'api/*',
            'admin', 'admin/*',
            'seller', 'seller/*',
            'dashboard', 'dashboard/*',
            'settings', 'settings/*',
            'cart',
            'checkout', 'checkout/*',
            'orders', 'orders/*',
        )) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
