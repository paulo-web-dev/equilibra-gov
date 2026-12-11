@extends('web.layout')
@section('title', $parameter->exists ? $parameter->city.'/'.$parameter->state : 'Nova regra municipal')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Administração · <a href="{{ route('admin.municipal.index') }}">Parâmetros municipais</a></p>
        <h1>{{ $parameter->exists ? $parameter->city.'/'.$parameter->state : 'Nova regra municipal' }}</h1>
    </div>
</div>
@error('parameter')<div class="alert error" role="alert">{{ $message }}</div>@enderror
<form class="card" method="POST" action="{{ $parameter->exists ? route('admin.municipal.update', $parameter) : route('admin.municipal.store') }}">
    @csrf
    @if ($parameter->exists) @method('PUT') @endif
    <div class="two">
        <div class="field">
            <label for="ibge_city_code">Código IBGE do município</label>
            <input id="ibge_city_code" type="text" inputmode="numeric" name="ibge_city_code" maxlength="7" value="{{ old('ibge_city_code', $parameter->ibge_city_code) }}" required>
            <p class="muted">7 dígitos (ex.: 3531001 = Monções/SP). Município e UF vêm da lista do IBGE.</p>
            @error('ibge_city_code')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="iss_includes_ibs_cbs">Base do ISS</label>
            <select id="iss_includes_ibs_cbs" name="iss_includes_ibs_cbs">
                <option value="1" @selected((string) old('iss_includes_ibs_cbs', $parameter->iss_includes_ibs_cbs ? '1' : '0') === '1')>Com IBS/CBS na base (padrão)</option>
                <option value="0" @selected((string) old('iss_includes_ibs_cbs', $parameter->iss_includes_ibs_cbs ? '1' : '0') === '0')>Sem IBS/CBS na base</option>
            </select>
        </div>
    </div>
    <div class="field">
        <input type="hidden" name="iss_rule_confirmed" value="0">
        <label class="check"><input type="checkbox" name="iss_rule_confirmed" value="1" @checked(old('iss_rule_confirmed', $parameter->iss_rule_confirmed))> Regra confirmada com a Fazenda municipal (sem confirmação, o relatório mostra o alerta com a premissa oposta)</label>
    </div>
    <div class="field">
        <label for="legal_source">Fonte (lei municipal, ofício, parecer)</label>
        <input id="legal_source" type="text" name="legal_source" value="{{ old('legal_source', $parameter->legal_source) }}">
        @error('legal_source')<p class="error">{{ $message }}</p>@enderror
    </div>
    <button class="btn" type="submit">Salvar</button>
</form>
@if ($parameter->exists)
    @include('web.admin.affected', ['affected' => $affected, 'action' => route('admin.municipal.rerun', $parameter)])
    <h2 class="mb-3 mt-8">Histórico desta regra</h2>
    @include('web.admin.history', ['revisions' => $revisions])
@endif
@endsection
