@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Páginas">
        @if ($paginator->onFirstPage())<span class="text-slate-500">‹ Anterior</span>
        @else<button type="button" class="rounded-lg border border-line bg-white px-3 py-1.5" wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled">‹ Anterior</button>@endif
        <span class="current">{{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<button type="button" class="rounded-lg border border-line bg-white px-3 py-1.5" wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled">Próxima ›</button>
        @else<span class="text-slate-500">Próxima ›</span>@endif
    </nav>
@endif
