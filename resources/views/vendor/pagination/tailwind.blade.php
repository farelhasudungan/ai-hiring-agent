@php
    $base = 'inline-flex min-h-10 min-w-10 items-center justify-center rounded-xl border px-3 text-sm font-medium transition duration-200';
    $idle = 'border-line bg-paper text-muted hover:border-subtle/60 hover:bg-fill hover:text-ink';
    $disabled = 'cursor-not-allowed border-line bg-paper text-subtle opacity-60';
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}">

        <div class="flex items-center justify-between gap-2 sm:hidden">
            @if ($paginator->onFirstPage())
                <span class="{{ $base }} {{ $disabled }} gap-1.5"><x-icon name="arrow-left" class="size-4" />{!! __('pagination.previous') !!}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $base }} {{ $idle }} gap-1.5"><x-icon name="arrow-left" class="size-4" />{!! __('pagination.previous') !!}</a>
            @endif

            <span class="text-xs text-muted tabular-nums">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $base }} {{ $idle }} gap-1.5">{!! __('pagination.next') !!}<x-icon name="arrow-right" class="size-4" /></a>
            @else
                <span class="{{ $base }} {{ $disabled }} gap-1.5">{!! __('pagination.next') !!}<x-icon name="arrow-right" class="size-4" /></span>
            @endif
        </div>

        <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between sm:gap-4">
            <p class="text-sm text-muted">
                {!! __('Showing') !!}
                @if ($paginator->firstItem())
                    <span class="font-medium text-ink">{{ $paginator->firstItem() }}</span>
                    {!! __('to') !!}
                    <span class="font-medium text-ink">{{ $paginator->lastItem() }}</span>
                @else
                    {{ $paginator->count() }}
                @endif
                {!! __('of') !!}
                <span class="font-medium text-ink">{{ $paginator->total() }}</span>
                {!! __('results') !!}
            </p>

            <div class="flex items-center gap-1.5 rtl:flex-row-reverse">
                @if ($paginator->onFirstPage())
                    <span aria-disabled="true" aria-label="{{ __('pagination.previous') }}" class="{{ $base }} {{ $disabled }}"><x-icon name="arrow-left" class="size-4" /></span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous') }}" class="{{ $base }} {{ $idle }}"><x-icon name="arrow-left" class="size-4" /></a>
                @endif

                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span aria-disabled="true" class="inline-flex min-h-10 min-w-8 items-center justify-center text-sm text-subtle">{{ $element }}</span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="{{ $base }} border-ink bg-ink text-paper tabular-nums">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="{{ $base }} {{ $idle }} tabular-nums" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next') }}" class="{{ $base }} {{ $idle }}"><x-icon name="arrow-right" class="size-4" /></a>
                @else
                    <span aria-disabled="true" aria-label="{{ __('pagination.next') }}" class="{{ $base }} {{ $disabled }}"><x-icon name="arrow-right" class="size-4" /></span>
                @endif
            </div>
        </div>
    </nav>
@endif
