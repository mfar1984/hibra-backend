{{-- Count on the left, round page numbers on the right. Used as $rows->links('admin.partials.pager'). --}}
@if ($paginator->total())
<nav class="pages" aria-label="Pages">
    <span>Showing <b>{{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }}</b> of <b>{{ number_format($paginator->total()) }}</b></span>
    @if ($paginator->hasPages())
    <span class="pg">
        @if ($paginator->onFirstPage())<span class="off" aria-hidden="true">‹</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">‹</a>@endif
        @foreach ($elements as $el)
            @if (is_string($el))<span class="gap">…</span>@endif
            @if (is_array($el))
                @foreach ($el as $n => $url)
                    @if ($n == $paginator->currentPage())<span class="on" aria-current="page">{{ $n }}</span>@else<a href="{{ $url }}">{{ $n }}</a>@endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page">›</a>@else<span class="off" aria-hidden="true">›</span>@endif
    </span>
    @endif
</nav>
@endif
