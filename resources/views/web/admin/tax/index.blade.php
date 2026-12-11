@php use App\Support\ReportFormat as F; @endphp
@extends('web.layout')
@section('title', 'Parâmetros tributários')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Administração</p>
        <h1>Parâmetros tributários</h1>
        <p class="muted">Alíquotas de CBS e IBS, redutor de compras governamentais e fator de transição do ISS/ICMS, por cenário e vigência. Valem para todos os órgãos; o motor sempre usa o parâmetro vigente na data. Cada alteração fica registrada.</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('admin.municipal.index') }}">Parâmetros municipais</a>
        <a class="btn" href="{{ route('admin.tax.create') }}">Novo parâmetro</a>
    </div>
</div>
<div class="table-wrap">
    <table class="list">
        <thead><tr><th>#</th><th>Cenário</th><th>Vigência</th><th class="num">CBS</th><th class="num">IBS</th><th class="num">Redutor</th><th class="num">ISS/ICMS</th><th>Status</th><th>Descrição</th><th></th></tr></thead>
        <tbody>
        @foreach ($parameters as $p)
            <tr>
                <td>{{ $p->id }}</td>
                <td>{{ $p->scenario->sourceLabel() }} <div class="muted">{{ $p->scenario->label() }}</div></td>
                <td>{{ F::date($p->valid_from->toDateString()) }} a {{ $p->valid_until ? F::date($p->valid_until->toDateString()) : 'em aberto' }}</td>
                <td class="num">{{ F::percent($p->cbs_rate, 2) }}</td>
                <td class="num">{{ F::percent($p->ibs_rate, 2) }}</td>
                <td class="num">{{ F::percent($p->government_purchase_reducer, 2) }}</td>
                <td class="num">{{ F::percent($p->iss_icms_factor, 0) }}</td>
                <td><span @class(['badge', 'ok' => $p->normative_status->value === 'vigente', 'warn' => $p->normative_status->value !== 'vigente'])>{{ $p->normative_status->label() }}</span></td>
                <td>{{ $p->description }}</td>
                <td><a class="btn small secondary" href="{{ route('admin.tax.edit', $p) }}">Editar</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<h2 class="mb-3 mt-8">Últimas alterações</h2>
@include('web.admin.history', ['revisions' => $revisions, 'showRecord' => true])
@endsection
