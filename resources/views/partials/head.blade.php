@php
    /**
     * Page metadata.
     *
     * Values come from the scoped Seo instance, falling back to Livewire's
     * layout `$title` variable (populated by `#[Title]`) and finally the site
     * name so no screen ever renders "DevFolio — DevFolio".
     */
    $seo = app(App\Support\Seo::class);
    $siteSettings = app(App\Services\SiteSettings::class);
    $appName = $siteSettings->brandName();
    $pageTitle = $seo->title ?? (isset($title) && is_string($title) && trim($title) !== '' ? trim($title) : null);
    $resolvedTitle = $pageTitle ?? $appName;
    $documentTitle = $pageTitle !== null && $pageTitle !== $appName
        ? $pageTitle.' — '.$appName
        : $appName;
    $jsonLdPayload = $seo->jsonLdPayload();
@endphp

<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

{{--
    CSRF token for fetch-based requests.

    Livewire injects its own token into its script tag, but the editor's AI
    calls are plain `fetch()` POSTs, which do not go through Livewire and so
    need a token they can read. Without this they are rejected with a 419.
--}}
<meta name="csrf-token" content="{{ csrf_token() }}" />


{{-- ------------------------------------------------------------------ --
 | Title / description
 --}}
<title>{{ $documentTitle }}</title>

<meta name="description" content="{{ $seo->resolvedDescription() }}" />
<meta name="author" content="{{ $seo->authorName ?? config('portfolio.author.name') }}" />
<meta name="color-scheme" content="light dark" />

{{--
    Browser chrome (mobile address bar, task switcher) follows the applied
    theme. Dark is the product default, so the static value is the dark
    canvas; `partials/theme-boot` and the theme toggle keep it in sync.
--}}
<meta name="theme-color" content="#0c0c0b" />

{{-- ------------------------------------------------------------------ --
 | Canonical + robots
 --}}
<link rel="canonical" href="{{ $seo->resolvedCanonical() }}" />

@if ($seo->noindex)
    <meta name="robots" content="noindex, nofollow" />
@endif

{{-- ------------------------------------------------------------------ --
 | Open Graph
 --}}
<meta property="og:site_name" content="{{ $appName }}" />
<meta property="og:type" content="{{ $seo->type }}" />
<meta property="og:title" content="{{ $resolvedTitle }}" />
<meta property="og:description" content="{{ $seo->resolvedDescription() }}" />
<meta property="og:url" content="{{ $seo->resolvedCanonical() }}" />
<meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) }}" />
<meta property="og:image" content="{{ $seo->resolvedImage() }}" />
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />

@if ($seo->publishedAt)
    <meta property="article:published_time" content="{{ $seo->publishedAt }}" />
@endif

@if ($seo->modifiedAt)
    <meta property="article:modified_time" content="{{ $seo->modifiedAt }}" />
@endif

@if ($seo->authorName)
    <meta property="article:author" content="{{ $seo->authorName }}" />
@endif

@foreach ($seo->tags as $tag)
    <meta property="article:tag" content="{{ $tag }}" />
@endforeach

{{-- ------------------------------------------------------------------ --
 | Twitter / X card
 --}}
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:title" content="{{ $resolvedTitle }}" />
<meta name="twitter:description" content="{{ $seo->resolvedDescription() }}" />
<meta name="twitter:image" content="{{ $seo->resolvedImage() }}" />

@if ($handle = $seo->handle())
    <meta name="twitter:creator" content="{{ $handle }}" />
    <meta name="twitter:site" content="{{ $handle }}" />
@endif

{{-- ------------------------------------------------------------------ --
 | Structured Data (JSON-LD)
 --}}
@if ($jsonLdPayload !== null)
    <script type="application/ld+json">{!! $jsonLdPayload !!}</script>
@endif

{{-- ------------------------------------------------------------------ --
 | Feeds + icons
 --}}
@unless ($seo->noindex)
    <link rel="alternate" type="application/rss+xml" title="{{ $appName }} — Writing" href="{{ url('/feed.xml') }}" />
@endunless

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
@include('partials.theme-boot')
