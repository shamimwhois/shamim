<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>{{ $code ?? 'Error' }} — {{ $title ?? __('Something went wrong') }} · {{ config('app.name') }}</title>
        <meta name="robots" content="noindex, nofollow" />
        <meta name="theme-color" content="#0f766e" />
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml" />
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48" />
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}" />
        <script>
            (function () {
                try {
                    var stored = window.localStorage.getItem('devfolio_theme');
                    var isDark = stored === 'light'
                        ? false
                        : stored === 'dark'
                            ? true
                            : window.matchMedia('(prefers-color-scheme: dark)').matches;
                    document.documentElement.classList.toggle('dark', isDark);
                } catch (e) {
                    document.documentElement.classList.add('dark');
                }
            })();
        </script>
        <style>
            :root {
                --bg: #fafaf9;
                --surface: #ffffff;
                --border: #e5e5e1;
                --ink: #141413;
                --muted: #5c5c56;
                --accent: #047857;
                --accent-ink: #ffffff;
            }
            .dark {
                --bg: #0c0c0b;
                --surface: #141413;
                --border: #272724;
                --ink: #f4f4f2;
                --muted: #9c9c94;
                --accent: #34d399;
                --accent-ink: #032219;
            }
            *, *::before, *::after { box-sizing: border-box; }
            body {
                margin: 0;
                min-height: 100vh;
                display: grid;
                place-items: center;
                padding: 2rem 1.25rem;
                background: var(--bg);
                color: var(--ink);
                font-family: 'Instrument Sans', ui-sans-serif, system-ui, -apple-system, sans-serif;
                -webkit-font-smoothing: antialiased;
            }
            .card {
                width: 100%;
                max-width: 34rem;
                background: var(--surface);
                border: 1px solid var(--border);
                border-radius: 0.75rem;
                padding: 2.25rem;
            }
            .code {
                font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
                font-size: 0.75rem;
                letter-spacing: 0.14em;
                text-transform: uppercase;
                color: var(--accent);
                margin: 0 0 0.75rem;
            }
            h1 {
                margin: 0 0 0.75rem;
                font-size: 1.75rem;
                line-height: 1.2;
                letter-spacing: -0.02em;
                font-weight: 600;
            }
            p {
                margin: 0 0 1.75rem;
                color: var(--muted);
                font-size: 0.95rem;
                line-height: 1.6;
            }
            .actions {
                display: flex;
                flex-wrap: wrap;
                gap: 0.75rem;
            }
            .btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                padding: 0.625rem 1.125rem;
                border-radius: 0.5rem;
                font-size: 0.875rem;
                font-weight: 500;
                text-decoration: none;
                border: 1px solid var(--border);
                color: var(--ink);
                background: transparent;
                cursor: pointer;
            }
            .btn-primary {
                background: var(--accent);
                border-color: var(--accent);
                color: var(--accent-ink);
            }
            .btn:focus-visible {
                outline: 2px solid var(--accent);
                outline-offset: 2px;
            }
        </style>
    </head>
    <body>
        <main class="card" role="main">
            <p class="code">HTTP {{ $code ?? '500' }}</p>
            <h1>{{ $title ?? __('Something went wrong') }}</h1>
            <p>{{ $message ?? __('An unexpected error occurred while handling your request.') }}</p>
            <div class="actions">
                <a class="btn btn-primary" href="{{ url('/') }}">{{ __('Back to home') }}</a>
                @auth
                    <a class="btn" href="{{ url(match (auth()->user()->role) { \App\Enums\AccountRole::Admin => '/admin', \App\Enums\AccountRole::Seller => '/seller', default => '/dashboard' }) }}">{{ __('Open workspace') }}</a>
                @endauth
                <button type="button" class="btn" onclick="window.history.length > 1 ? window.history.back() : window.location.assign('/')">
                    {{ __('Go back') }}
                </button>
            </div>
        </main>
    </body>
</html>
