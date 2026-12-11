<div wire:poll.10s class="alert atencao" role="status" data-testid="extracao-andamento">
    <x-icon name="loader-circle" class="h-5 w-5 animate-spin" />
    <div><strong>Extração em andamento</strong> ({{ $pending }} {{ $pending === 1 ? 'documento' : 'documentos' }}). Os campos aparecem aqui sozinhos quando ela terminar; você pode continuar conferindo o que já chegou.</div>
</div>
