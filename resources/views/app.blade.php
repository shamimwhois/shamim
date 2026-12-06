<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $seo->title ?? $brandName }}</title>
    <meta name="description" content="{{ $seo->description ?? '' }}">
    <meta property="og:title" content="{{ $seo->title ?? $brandName }}">
    <meta property="og:description" content="{{ $seo->description ?? '' }}">
    <meta property="og:type" content="{{ $seo->type }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('og-image.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="alternate" type="application/rss+xml" title="{{ $brandName }} RSS Feed" href="{{ route('feed') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|jetbrains-mono:400,500,600&display=swap" rel="stylesheet">
    <script>
        (() => {
            const stored = localStorage.getItem('devfolio_theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const theme = stored === 'light' || stored === 'dark' ? stored : (prefersDark ? 'dark' : 'light');
            document.documentElement.classList.toggle('dark', theme === 'dark');
            document.documentElement.dataset.theme = theme;
        })();
    </script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/ts/main.tsx'])
</head>
<body class="bg-[var(--bg-canvas)] text-[var(--text-primary)] selection:bg-emerald-500/20 selection:text-emerald-700 dark:selection:text-emerald-300">
    <div id="root"></div>
</body>
</html>
