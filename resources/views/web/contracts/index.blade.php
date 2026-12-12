@extends('web.layout')
@section('title', 'Contratos')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Carteira</p>
        <h1>Contratos</h1>
        <p class="muted">Rascunhos vêm da extração por IA e precisam de conferência; só o contrato conferido entra na análise. O veredito é o da última análise.</p>
    </div>
    @can('create', App\Models\ContractDocument::class)<div class="actions"><a class="btn" href="{{ route('documents.create') }}"><x-icon name="upload" /> Enviar documentos</a></div>@endcan
</div>
<livewire:contracts-table />
@endsection
