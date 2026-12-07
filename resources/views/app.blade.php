<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $seo->title ?? $brandName }}</title>
    <meta name="description" content="{{ $seo->resolvedDescription() }}">
    @if ($seo->keywords)
        <meta name="keywords" content="{{ $seo->keywords }}">
    @endif
    @if ($seo->authorName)
        <meta name="author" content="{{ $seo->authorName }}">
    @endif
    <meta name="robots" content="{{ $seo->robotsDirective() }}">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#f8f7f4">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#0b0e13">
    <link rel="canonical" href="{{ $seo->resolvedCanonical() }}">

    <meta property="og:site_name" content="{{ $brandName }}">
    <meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) }}">
    <meta property="og:title" content="{{ $seo->title ?? $brandName }}">
    <meta property="og:description" content="{{ $seo->resolvedDescription() }}">
    <meta property="og:type" content="{{ $seo->type }}">
    <meta property="og:url" content="{{ $seo->resolvedCanonical() }}">
    <meta property="og:image" content="{{ $seo->resolvedImage() }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $seo->title ?? $brandName }}">
    @if ($seo->publishedAt)
        <meta property="article:published_time" content="{{ $seo->publishedAt }}">
    @endif
    @if ($seo->modifiedAt)
        <meta property="article:modified_time" content="{{ $seo->modifiedAt }}">
    @endif
    @foreach ($seo->tags as $tag)
        <meta property="article:tag" content="{{ $tag }}">
    @endforeach

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo->title ?? $brandName }}">
    <meta name="twitter:description" content="{{ $seo->resolvedDescription() }}">
    <meta name="twitter:image" content="{{ $seo->resolvedImage() }}">
    @if ($seo->handle())
        <meta name="twitter:creator" content="{{ $seo->handle() }}">
        <meta name="twitter:site" content="{{ $seo->handle() }}">
    @endif

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <link rel="alternate" type="application/rss+xml" title="{{ $brandName }} RSS Feed" href="{{ route('feed') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|jetbrains-mono:400,500,600&display=swap" rel="stylesheet">

    @if ($seo->jsonLdPayload())
        <script type="application/ld+json">{!! $seo->jsonLdPayload() !!}</script>
    @endif

    <script>
        (() => {
            const defaults = {{ \Illuminate\Support\Js::from($appearance ?? ['theme_preset' => 'autonomous-emerald', 'radius' => 'balanced', 'background_grid' => 'on']) }};
            const stored = localStorage.getItem('devfolio_theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const mode = stored === 'light' || stored === 'dark' ? stored : (prefersDark ? 'dark' : 'light');
            const root = document.documentElement;
            root.classList.toggle('dark', mode === 'dark');
            root.setAttribute('theme-mode', mode);
            root.dataset.theme = defaults.theme_preset || 'autonomous-emerald';
            root.dataset.radius = defaults.radius || 'balanced';
            root.dataset.grid = defaults.background_grid || 'on';
        })();
    </script>
    @if (request()->is('tg-admin', 'tg-admin/*'))
        <script src="https://telegram.org/js/telegram-web-app.js"></script>
    @endif
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/ts/main.tsx'])
</head>
<body class="bg-[var(--bg-canvas)] text-[var(--text-primary)] selection:bg-[var(--accent-soft)] selection:text-[var(--accent-ink)]">
    <div id="root"></div>
    <noscript>
        <main style="max-width:720px;margin:3rem auto;padding:1.5rem;font-family:system-ui,sans-serif;line-height:1.6">
            <h1>{{ $seo->noscriptHeading ?? $seo->title ?? $brandName }}</h1>
            <p>{{ $seo->noscriptBody ?? $seo->resolvedDescription() }}</p>
            <nav>
                <a href="{{ url('/') }}">Portfolio</a> ·
                <a href="{{ url('/about') }}">About</a> ·
                <a href="{{ url('/resume') }}">Resume</a> ·
                <a href="{{ url('/blog') }}">Writing</a> ·
                <a href="{{ url('/marketplace') }}">Marketplace</a>
            </nav>
        </main>
    </noscript>
</body>
</html>
