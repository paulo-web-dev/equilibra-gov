@php
    $pct = fn ($v) => $v === null ? '' : str_replace('.', ',', rtrim(rtrim((string) $v, '0'), '.'));
    $val = fn (string $field, $default) => old($field, $default);
@endphp
@extends('web.layout')
@section('title', $parameter->exists ? 'Parâmetro #'.$parameter->id : 'Novo parâmetro tributário')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Administração · <a href="{{ route('admin.tax.index') }}">Parâmetros tributários</a></p>
        <h1>{{ $parameter->exists ? 'Parâmetro #'.$parameter->id : 'Novo parâmetro tributário' }}</h1>
        <p class="muted">Percentuais em pontos percentuais (10,4 = 10,4%). Não pode haver vigências sobrepostas no mesmo cenário.</p>
    </div>
</div>
@error('parameter')<div class="alert error" role="alert">{{ $message }}</div>@enderror
<form class="card" method="POST" action="{{ $parameter->exists ? route('admin.tax.update', $parameter) : route('admin.tax.store') }}">
    @csrf
    @if ($parameter->exists) @method('PUT') @endif
    <div class="two">
        <div class="field">
            <label for="scenario">Cenário</label>
            <select id="scenario" name="scenario">
                @foreach ($scenarios as $s)<option value="{{ $s->value }}" @selected($val('scenario', $parameter->scenario?->value) === $s->value)>{{ $s->sourceLabel() }} — {{ $s->label() }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="normative_status">Status normativo</label>
            <select id="normative_status" name="normative_status">
                @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($val('normative_status', $parameter->normative_status?->value) === $s->value)>{{ $s->label() }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="valid_from">Início da vigência</label>
            <input id="valid_from" type="date" name="valid_from" value="{{ $val('valid_from', $parameter->valid_from?->toDateString()) }}" required>
            @error('valid_from')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="valid_until">Fim da vigência (vazio = em aberto)</label>
            <input id="valid_until" type="date" name="valid_until" value="{{ $val('valid_until', $parameter->valid_until?->toDateString()) }}">
            @error('valid_until')<p class="error">{{ $message }}</p>@enderror
        </div>
        @foreach (['cbs_rate' => 'Alíquota da CBS (%)', 'ibs_rate' => 'Alíquota do IBS (%)', 'government_purchase_reducer' => 'Redutor de compras governamentais (%)', 'iss_icms_factor' => 'Fator de transição do ISS/ICMS (%)'] as $field => $label)
            <div class="field">
                <label for="{{ $field }}">{{ $label }}</label>
                <input id="{{ $field }}" type="text" inputmode="decimal" name="{{ $field }}" value="{{ $val($field, $pct($parameter->getAttribute($field))) }}" required>
                @error($field)<p class="error">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </div>
    <div class="field">
        <label for="description">Descrição</label>
        <input id="description" type="text" name="description" value="{{ $val('description', $parameter->description) }}" required>
        @error('description')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="legal_source">Fonte normativa</label>
        <textarea id="legal_source" name="legal_source" rows="3" required>{{ $val('legal_source', $parameter->legal_source) }}</textarea>
        @error('legal_source')<p class="error">{{ $message }}</p>@enderror
    </div>
    <button class="btn" type="submit">Salvar</button>
</form>
@if ($parameter->exists)
    @include('web.admin.affected', ['affected' => $affected, 'action' => route('admin.tax.rerun', $parameter)])
    <h2 class="mb-3 mt-8">Histórico deste parâmetro</h2>
    @include('web.admin.history', ['revisions' => $revisions])
@endif
@endsection
