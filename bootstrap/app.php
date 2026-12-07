<?php

use App\Http\Middleware\AuthenticateTelegramMiniApp;
use App\Http\Middleware\AuthenticateWebSession;
use App\Http\Middleware\EnsureAccountPermission;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         * Global security headers on every API and SPA response.
         */
        $middleware->append(SecurityHeaders::class);

        /*
         * Enable Sanctum stateful SPA cookie auth alongside Bearer token auth.
         */
        $middleware->statefulApi();

        /*
         * Invalidate stale sessions when a user's password changes or resets,
         * and immediately block suspended accounts.
         */
        $middleware->web(append: [
            AuthenticateWebSession::class,
            EnsureNotSuspended::class,
        ]);

        $middleware->api(append: [
            EnsureNotSuspended::class,
        ]);

        /*
         * Payment and Telegram Bot webhooks authenticate via cryptographic secrets.
         */
        $middleware->validateCsrfTokens(except: [
            'webhooks/payments/*',
            'webhooks/telegram',
        ]);

        $middleware->alias([
            'permission' => EnsureAccountPermission::class,
            'telegram.miniapp' => AuthenticateTelegramMiniApp::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*', 'webhooks/*') || $request->expectsJson(),
        );
    })->create();
