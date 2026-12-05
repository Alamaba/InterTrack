@if ($paginator->hasPages())
    <nav class="pager" aria-label="Pagination">
        @if ($paginator->onFirstPage())<span></span>@else<a class="btn btn-sm" href="{{ $paginator->previousPageUrl() }}">← Précédent</a>@endif
        <span class="muted small">Page {{ $paginator->currentPage() }} sur {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<a class="btn btn-sm" href="{{ $paginator->nextPageUrl() }}">Suivant →</a>@else<span></span>@endif
    </nav>
@endif
