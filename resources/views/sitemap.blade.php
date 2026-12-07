{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    {{-- Canonical static pages --}}
    <url>
        <loc>{{ route('home') }}</loc>
        @if (! empty($staticLastMod))
            <lastmod>{{ $staticLastMod->toAtomString() }}</lastmod>
        @endif
        <changefreq>weekly</changefreq>
        <priority>1.0</priority>
    </url>
    <url>
        <loc>{{ route('blog.index') }}</loc>
        @if (! empty($staticLastMod))
            <lastmod>{{ $staticLastMod->toAtomString() }}</lastmod>
        @endif
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    <url>
        <loc>{{ route('social.index') }}</loc>
        @if (! empty($staticLastMod))
            <lastmod>{{ $staticLastMod->toAtomString() }}</lastmod>
        @endif
        <changefreq>daily</changefreq>
        <priority>0.7</priority>
    </url>
    <url>
        <loc>{{ route('marketplace.index') }}</loc>
        @if (! empty($staticLastMod))
            <lastmod>{{ $staticLastMod->toAtomString() }}</lastmod>
        @endif
        <changefreq>weekly</changefreq>
        <priority>0.8</priority>
    </url>
    <url>
        <loc>{{ route('about') }}</loc>
        @if (! empty($staticLastMod))
            <lastmod>{{ $staticLastMod->toAtomString() }}</lastmod>
        @endif
        <changefreq>monthly</changefreq>
        <priority>0.7</priority>
    </url>
    <url>
        <loc>{{ route('resume') }}</loc>
        @if (! empty($staticLastMod))
            <lastmod>{{ $staticLastMod->toAtomString() }}</lastmod>
        @endif
        <changefreq>monthly</changefreq>
        <priority>0.7</priority>
    </url>
    <url>
        <loc>{{ route('reviews.index') }}</loc>
        @if (! empty($staticLastMod))
            <lastmod>{{ $staticLastMod->toAtomString() }}</lastmod>
        @endif
        <changefreq>weekly</changefreq>
        <priority>0.8</priority>
    </url>

    {{-- Published posts --}}
    @foreach ($posts as $post)
        <url>
            <loc>{{ route('blog.show', $post) }}</loc>
            @if ($post->updated_at ?? $post->published_at)
                <lastmod>{{ ($post->updated_at ?? $post->published_at)->toAtomString() }}</lastmod>
            @endif
            <changefreq>monthly</changefreq>
            <priority>{{ $post->is_featured ? '0.9' : '0.8' }}</priority>
        </url>
    @endforeach

    {{-- Published marketplace packages --}}
    @foreach ($products as $product)
        <url>
            <loc>{{ route('marketplace.show', $product) }}</loc>
            @if ($product->updated_at ?? $product->published_at)
                <lastmod>{{ ($product->updated_at ?? $product->published_at)->toAtomString() }}</lastmod>
            @endif
            <changefreq>weekly</changefreq>
            <priority>{{ $product->is_featured ? '0.8' : '0.7' }}</priority>
        </url>
    @endforeach
</urlset>
