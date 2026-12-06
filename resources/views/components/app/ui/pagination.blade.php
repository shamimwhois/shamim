@props([
    'paginator',
    'label' => null,
])

@php
    /**
     * Pagination wrapper.
     *
     * Renders the site's own pagination view (vendor/pagination/devfolio) so the
     * controls share the numeric language used everywhere else, and prepends the
     * "showing X–Y of Z" count.
     */
@endphp

@if ($paginator->hasPages())
    <nav
        {{ $attributes->merge(['class' => 'flex flex-col items-center justify-between gap-4 border-t border-sui-hairline pt-6 sm:flex-row']) }}
        role="navigation"
        aria-label="{{ $label ?? 'Pagination' }}"
    >
        <p class="font-mono text-2xs text-sui-muted">
            Showing
            <span class="font-medium text-sui-ink">{{ $paginator->firstItem() }}</span>
            –
            <span class="font-medium text-sui-ink">{{ $paginator->lastItem() }}</span>
            of
            <span class="font-medium text-sui-ink">{{ $paginator->total() }}</span>
        </p>

        <div>
            {{ $paginator->onEachSide(1)->links('vendor.pagination.devfolio') }}
        </div>
    </nav>
@endif
