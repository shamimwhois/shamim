@props([
    'post',
    'featured' => false,
    'headingLevel' => 'h3',
    'showExcerpt' => true,
])

@php
    /**
     * The blog post card — the single most repeated component on the site.
     *
     * Rendered in three contexts:
     *   - a grid on the blog index (default)
     *   - a wide "featured" slot on the landing page (`featured`)
     *   - a compact row in related-posts rails
     *
     * The whole card is one link target. Nested interactive elements (tags) are
     * rendered as separate links positioned above the card link via
     * `relative z-10`, so the tag remains independently clickable without
     * breaking the "card is a link" affordance.
     */
    $level = in_array($headingLevel, ['h2', 'h3', 'h4'], true) ? $headingLevel : 'h3';
    $category = $post->category;
    $commentCount = isset($post->comments_count)
        ? (int) $post->comments_count
        : ($post->relationLoaded('comments') ? $post->comments->count() : null);
@endphp

<article
    @class([
        'group relative flex flex-col overflow-hidden card-surface hover:border-ink-300 hover:shadow-raise dark:hover:border-ink-700',
    ])
    data-post-card
    data-depth-card
>
    {{-- Accent rail — draws in on hover --}}
    <span
        aria-hidden="true"
        class="absolute inset-y-0 left-0 w-0.5 origin-top scale-y-0 bg-signal-600 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-y-100 group-focus-within:scale-y-100 dark:bg-signal-400"
    ></span>

    <div @class(['flex flex-1 flex-col', 'p-5 sm:p-6' => ! $featured, 'p-6 sm:p-8' => $featured])>
        {{-- Category ribbon --}}
        @if ($category || $post->is_featured)
            <div class="mb-3 flex items-center gap-2">
                @if ($category)
                    <a
                        href="{{ route('blog.index', ['category' => $category->slug]) }}"
                        wire:navigate
                        class="relative z-10 font-mono text-2xs font-medium uppercase tracking-widest text-signal-700 transition-colors hover:text-signal-800 dark:text-signal-400 dark:hover:text-signal-300"
                    >
                        {{ $category->name }}
                    </a>
                @endif

                @if ($category && $post->is_featured)
                    <span aria-hidden="true" class="text-ink-300 dark:text-ink-700">/</span>
                @endif

                @if ($post->is_featured)
                    <span class="font-mono text-2xs font-medium uppercase tracking-widest text-amber-800 dark:text-amber-300">
                        Featured
                    </span>
                @endif
            </div>
        @endif

        {{-- Title --}}
        <{{ $level }} @class([
            'font-semibold tracking-tight text-ink-900 dark:text-ink-50',
            'text-xl leading-snug' => ! $featured,
            'max-w-3xl text-2xl leading-tight sm:text-3xl' => $featured,
        ])>
            <a
                href="{{ route('blog.show', $post) }}"
                wire:navigate
                class="after:absolute after:inset-0 after:content-[''] focus:outline-none"
            >
                {{ $post->title }}
            </a>
        </{{ $level }}>

        {{-- Excerpt --}}
        @if ($showExcerpt && filled($post->excerpt))
            <p @class([
                'mt-3 text-ink-600 dark:text-ink-400',
                'text-sm leading-relaxed line-clamp-3' => ! $featured,
                'max-w-2xl text-base leading-relaxed line-clamp-3' => $featured,
            ])>
                {{ $post->excerpt }}
            </p>
        @endif

        <div class="flex-1"></div>

        {{-- Tags --}}
        @if ($post->relationLoaded('tags') && $post->tags->isNotEmpty())
            <ul class="mt-5 flex flex-wrap gap-1.5">
                @foreach ($post->tags->take(4) as $tag)
                    <li>
                        <a
                            href="{{ route('blog.index', ['tag' => $tag->slug]) }}"
                            wire:navigate
                            class="tag-pill relative z-10"
                        >
                            {{ $tag->name }}
                        </a>
                    </li>
                @endforeach

                @if ($post->tags->count() > 4)
                    <li class="tag-pill pointer-events-none">
                        +{{ $post->tags->count() - 4 }}
                    </li>
                @endif
            </ul>
        @endif

        {{-- Metadata rail --}}
        <div class="mt-5 flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-ink-200 pt-4 font-mono text-2xs text-ink-600 dark:border-ink-800 dark:text-ink-400">
            <time datetime="{{ $post->published_at?->toIso8601String() }}">
                {{ $post->published_at?->format('M j, Y') }}
            </time>
            <span aria-hidden="true">·</span>
            <span>{{ $post->readingTimeLabel() }}</span>

            @if (($post->view_count ?? 0) > 0)
                <span aria-hidden="true">·</span>
                <span>{{ number_format($post->view_count) }} views</span>
            @endif

            @if ($commentCount !== null && $commentCount > 0)
                <span aria-hidden="true">·</span>
                <span>{{ $commentCount }} {{ Str::plural('comment', $commentCount) }}</span>
            @endif
        </div>
    </div>
</article>
