@php use App\Support\ReportFormat as F; @endphp
@extends('web.layout')
@section('title', 'Contratos')
@section('content')
<div class="page-head">
    <div>
        <h1>Contratos</h1>
        <p class="muted">Rascunhos vêm da extração por IA e precisam de conferência; só o contrato conferido entra na análise.</p>
    </div>
    <div class="actions"><a class="btn" href="{{ route('documents.create') }}">Enviar documentos</a></div>
</div>

<form class="inline card" method="GET" action="{{ route('contracts.index') }}">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Número, objeto ou contratada" aria-label="Buscar">
    <select name="status" aria-label="Situação">
        <option value="">Todas as situações</option>
        @foreach (\App\Enums\ContractStatus::cases() as $status)
            <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
        @endforeach
    </select>
    <button class="btn secondary" type="submit">Filtrar</button>
</form>

@if ($contracts->isEmpty())
    <div class="card">Nenhum contrato encontrado. <a href="{{ route('documents.create') }}">Envie o PDF de um contrato</a> para começar.</div>
@else
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Contrato</th><th>Contratada</th><th>Situação</th><th class="num">Valor global</th><th>Vigência</th><th class="num">Docs</th><th></th></tr></thead>
            <tbody>
            @foreach ($contracts as $contract)
                <tr>
                    <td>
                        <strong>{{ $contract->number ?? 'Rascunho #'.$contract->id }}</strong>
                        <div class="muted">{{ \Illuminate\Support\Str::limit($contract->object ?? 'Objeto ainda não conferido', 80) }}</div>
                    </td>
                    <td>{{ $contract->supplier?->legal_name ?? '—' }}</td>
                    <td><span @class(['badge', 'warn' => $contract->isDraft(), 'ok' => ! $contract->isDraft()])>{{ $contract->status->label() }}</span></td>
                    <td class="num">{{ F::money($contract->total_value) }}</td>
                    <td>{{ $contract->starts_on ? F::date($contract->starts_on->toDateString()) : '—' }} a {{ $contract->ends_on ? F::date($contract->ends_on->toDateString()) : '—' }}</td>
                    <td class="num">{{ $contract->documents_count }}</td>
                    <td>
                        @if ($contract->isDraft())
                            <a class="btn small" href="{{ route('contracts.review', $contract) }}">Conferir</a>
                        @else
                            <a class="btn small secondary" href="{{ route('contracts.show', $contract) }}">Ver análise</a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @include('web.partials.pagination', ['paginator' => $contracts])
@endif
@endsection
