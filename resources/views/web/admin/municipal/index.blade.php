@extends('web.layout')
@section('title', 'Parâmetros municipais')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Administração</p>
        <h1>Parâmetros municipais</h1>
        <p class="muted">Regra do ISS de cada município: se o IBS/CBS entra ou não na base do ISS. Sem regra cadastrada, o motor usa "ISS com IBS/CBS na base" e alerta para confirmar com a Fazenda municipal.</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('admin.tax.index') }}">Parâmetros tributários</a>
        <a class="btn" href="{{ route('admin.municipal.create') }}">Nova regra</a>
    </div>
</div>
@if ($parameters->isEmpty())
    <div class="card">Nenhum município com regra cadastrada.</div>
@else
<div class="table-wrap">
    <table class="list">
        <thead><tr><th>Município</th><th>Código IBGE</th><th>Base do ISS</th><th>Confirmada</th><th>Fonte</th><th></th></tr></thead>
        <tbody>
        @foreach ($parameters as $p)
            <tr>
                <td>{{ $p->city }}/{{ $p->state }}</td>
                <td>{{ $p->ibge_city_code }}</td>
                <td>{{ $p->iss_includes_ibs_cbs ? 'Com IBS/CBS na base' : 'Sem IBS/CBS na base' }}</td>
                <td><span @class(['badge', 'ok' => $p->iss_rule_confirmed, 'warn' => ! $p->iss_rule_confirmed])>{{ $p->iss_rule_confirmed ? 'Sim' : 'Não' }}</span></td>
                <td>{{ $p->legal_source ?? '—' }}</td>
                <td><a class="btn small secondary" href="{{ route('admin.municipal.edit', $p) }}">Editar</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
<h2 class="mb-3 mt-8">Últimas alterações</h2>
@include('web.admin.history', ['revisions' => $revisions, 'showRecord' => true])
@endsection
