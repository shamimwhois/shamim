<?php

use App\Http\Middleware\EnsureAccountPermission;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         * Global security headers on every response (clickjacking, MIME
         * sniffing, referrer protection, CSP, and HSTS on HTTPS).
         */
        $middleware->append(SecurityHeaders::class);

        /*
         * Invalidate stale sessions when a user's password changes or resets.
         */
        $middleware->web(append: [
            AuthenticateSession::class,
        ]);

        /*
         * Account-level permission guard, used as `permission:post:publish` on
         * routes that must not even render for an unauthorised account.
         */
        $middleware->validateCsrfTokens(except: [
            'webhooks/payments/*',
        ]);

        $middleware->alias([
            'permission' => EnsureAccountPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*', 'editor/ai/*', 'webhooks/payments/*') || $request->expectsJson(),
        );
    })->create();
