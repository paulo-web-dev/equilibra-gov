@extends('web.layout')
@section('title', 'Documentos')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Documentos</p>
        <h1>Documentos enviados</h1>
        <p class="muted">A triagem lê só a 1ª página e pula projetos, memoriais, pareceres, avisos de sessão, relatórios do próprio Equilibra.gov e documentos que não são da contratação. A extração completa roda em segundo plano.</p>
    </div>
    @can('create', App\Models\ContractDocument::class)<div class="actions"><a class="btn" href="{{ route('documents.create') }}"><x-icon name="upload" /> Enviar documentos</a></div>@endcan
</div>
<livewire:documents-table />
@endsection
