<nav class="pages" aria-label="Pages">
    @if ($paginator->onFirstPage())<span class="ghost sm off">Previous</span>@else<a class="ghost sm" href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
    <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
    @if ($paginator->hasMorePages())<a class="ghost sm" href="{{ $paginator->nextPageUrl() }}">Next</a>@else<span class="ghost sm off">Next</span>@endif
</nav>
