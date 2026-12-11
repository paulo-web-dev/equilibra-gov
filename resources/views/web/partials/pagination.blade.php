@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Páginas">
        @if ($paginator->onFirstPage())<span class="muted">‹ Anterior</span>@else<a href="{{ $paginator->previousPageUrl() }}">‹ Anterior</a>@endif
        <span class="current">{{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Próxima ›</a>@else<span class="muted">Próxima ›</span>@endif
    </nav>
@endif
