@props([
    'comment',
    'isReply' => false,
    'postAuthorId' => null,
    'canReply' => false,
])

@php
    /**
     * A single comment in the thread.
     *
     * Status badges are only shown to moderators — a reader has no business
     * seeing "Awaiting moderation" on someone else's comment. The post's
     * author id is passed in explicitly so rendering a thread never lazy-loads
     * `$comment->post` under strict Eloquent mode.
     */
    $authorId = $postAuthorId ?? ($comment->relationLoaded('post') ? $comment->post?->user_id : null);
    $canModerate = auth()->check() && (
        auth()->user()->can(\App\Enums\AccountPermission::ModerateComments->value)
        || ($authorId !== null && auth()->id() === $authorId)
    );
@endphp

<article {{ $attributes->merge(['class' => '']) }}>
    <div class="flex gap-4">
        {{-- Avatar: initials, monospace. No gravatar, no external request. --}}
        <div
            aria-hidden="true"
            @class([
                'grid shrink-0 place-items-center rounded-md border font-mono font-semibold',
                'size-9 text-xs' => ! $isReply,
                'size-8 text-2xs' => $isReply,
                'border-ink-200 bg-ink-50 text-ink-600 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-300' => true,
            ])
        >
            {{ Str::of($comment->user->name)->substr(0, 1)->upper() }}
        </div>

        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <p class="text-sm font-semibold tracking-tight text-ink-900 dark:text-ink-50">
                    {{ $comment->user->name }}
                </p>

                <time datetime="{{ $comment->created_at?->toIso8601String() }}" class="font-mono text-2xs text-ink-500 dark:text-ink-400">
                    {{ $comment->created_at?->diffForHumans() }}
                </time>

                @if ($canModerate && ! $comment->isApproved())
                    <span class="rounded-xs border border-amber-300/60 bg-amber-50 px-1.5 py-0.5 font-mono text-2xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-950/40 dark:text-amber-300">
                        {{ $comment->status->label() }}
                    </span>
                @endif

                @if ($isReply)
                    <span class="font-mono text-2xs text-ink-500 dark:text-ink-400">reply</span>
                @endif
            </div>

            <div class="mt-2 text-sm leading-relaxed text-ink-700 dark:text-ink-300">
                {!! nl2br(e($comment->body)) !!}
            </div>

            @if (! $isReply && $canReply)
                <div class="mt-3">
                    <button
                        type="button"
                        wire:click="startReply({{ $comment->id }})"
                        @click="document.getElementById('comment-body')?.scrollIntoView({ behavior: 'smooth', block: 'center' })"
                        class="font-mono text-2xs text-ink-500 transition-colors hover:text-signal-700 dark:text-ink-400 dark:hover:text-signal-400"
                    >
                        Reply
                    </button>
                </div>
            @endif
        </div>
    </div>
</article>
