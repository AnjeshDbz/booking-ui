@if ($paginator->hasPages())
<nav class="pager" role="navigation" aria-label="Pagination">
    @if ($paginator->onFirstPage())
        <span class="disabled" aria-hidden="true"><i data-lucide="chevron-left"></i></span>
    @else
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page"><i data-lucide="chevron-left"></i></a>
    @endif

    @isset($elements)
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="gap">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="current" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
    @endisset

    @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page"><i data-lucide="chevron-right"></i></a>
    @else
        <span class="disabled" aria-hidden="true"><i data-lucide="chevron-right"></i></span>
    @endif
</nav>
@endif
