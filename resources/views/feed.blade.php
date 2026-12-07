{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0"
     xmlns:atom="http://www.w3.org/2005/Atom"
     xmlns:content="http://purl.org/rss/1.0/modules/content/"
     xmlns:dc="http://purl.org/dc/elements/1.1/">
    <channel>
        <title>{{ $brandName ?? config('app.name') }} — Writing</title>
        <link>{{ route('blog.index') }}</link>
        <description>{{ $tagline ?? config('portfolio.author.tagline') }}</description>
        <language>{{ str_replace('_', '-', app()->getLocale()) }}</language>
        <lastBuildDate>{{ now()->toRfc2822String() }}</lastBuildDate>

        <atom:link href="{{ route('feed') }}" rel="self" type="application/rss+xml" />

        @foreach ($posts as $post)
            @php
                $stripXmlControl = static fn (string $v): string => preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v) ?? '';
                $safeExcerpt = str_replace(']]>', ']]]]><![CDATA[>', e($stripXmlControl((string) ($post->excerpt ?? ''))));
                $safeBodyHtml = str_replace(']]>', ']]]]><![CDATA[>', $stripXmlControl((string) ($post->body_html ?? '')));
            @endphp
            <item>
                <title>{{ $stripXmlControl($post->title) }}</title>
                <link>{{ route('blog.show', $post) }}</link>
                <guid isPermaLink="true">{{ route('blog.show', $post) }}</guid>
                @if ($post->published_at)
                    <pubDate>{{ $post->published_at->toRfc2822String() }}</pubDate>
                @endif
                <dc:creator>{{ $stripXmlControl($post->user->name) }}</dc:creator>

                @if ($post->category)
                    <category>{{ $stripXmlControl($post->category->name) }}</category>
                @endif

                @foreach ($post->tags as $tag)
                    <category>{{ $stripXmlControl($tag->name) }}</category>
                @endforeach

                <description><![CDATA[{!! $safeExcerpt !!}]]></description>
                <content:encoded><![CDATA[{!! $safeBodyHtml !!}]]></content:encoded>
            </item>
        @endforeach
    </channel>
</rss>
