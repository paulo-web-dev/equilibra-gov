@php
    use App\Support\ReportFormat as F;
    $registry = $tenant->registry;
    $canEdit = auth()->user()->can('updateProfile', $tenant);
@endphp
@extends('web.layout')
@section('title', 'Minha empresa')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Gestão da empresa</p>
        <h1>{{ $tenant->legal_name }}</h1>
        <p class="muted">Empresa · CNPJ {{ $tenant->formattedCnpj() }} · {{ $tenant->city }}/{{ $tenant->state->value }}</p>
    </div>
    <div class="actions">
        @if ($canEdit)<form method="POST" action="{{ route('company.refresh') }}">@csrf<button class="btn secondary" type="submit"><x-icon name="refresh-cw" /> Consultar a Receita Federal</button></form>@endif
        <a class="btn secondary" href="{{ route('users.index') }}"><x-icon name="users" /> Usuários</a>
    </div>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <section class="card" aria-labelledby="regime-titulo">
        <h2 id="regime-titulo" class="card-title"><x-icon name="landmark" class="h-5 w-5 text-brand-700" /> Regime tributário</h2>
        <p class="m-0 text-sm">Informado pela empresa: <strong data-testid="regime-informado">{{ $tenant->tax_regime?->label() ?? 'não informado' }}</strong></p>
        @if ($suggestion)
            <p class="muted mt-1 text-sm" data-testid="regime-sugerido">Receita Federal: {{ $suggestion['regime']?->label() ?? 'regime não identificado' }} ({{ $suggestion['detail'] }}).</p>
            @if ($suggestion['regime'] && $tenant->tax_regime && $suggestion['regime'] !== $tenant->tax_regime)
                <div class="alert atencao"><x-icon name="triangle-alert" /><div>O regime informado difere do indicado pela Receita Federal. Confira: o regime define a carga anterior à reforma e os créditos.</div></div>
            @endif
        @endif
        @if ($canEdit)
            <form method="POST" action="{{ route('company.regime') }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf @method('PUT')
                <div class="field m-0 min-w-64">
                    <label for="tax_regime">Regime</label>
                    <select id="tax_regime" name="tax_regime">
                        <option value="">Não informado</option>
                        @foreach ($regimes as $r)<option value="{{ $r->value }}" @selected($tenant->tax_regime === $r)>{{ $r->label() }}</option>@endforeach
                    </select>
                </div>
                <button class="btn" type="submit"><x-icon name="check" /> Salvar regime</button>
            </form>
        @endif
        <p class="muted mt-3 text-xs">O regime informado vale para os contratos executados pelo CNPJ da empresa. Depois de mudar, use "Refazer análise" em cada contrato.</p>
    </section>

    <section class="card" aria-labelledby="receita-titulo">
        <h2 id="receita-titulo" class="card-title"><x-icon name="building-2" class="h-5 w-5 text-brand-700" /> Receita Federal</h2>
        @if ($registry)
            <dl class="kv" data-testid="dados-receita">
                <dt>Razão social</dt><dd>{{ $registry['legal_name'] ?? '—' }}</dd>
                <dt>Situação</dt><dd>{{ $registry['registration_status'] ?? '—' }}@if ($registry['registration_status_date'] ?? null) desde {{ F::date($registry['registration_status_date']) }}@endif</dd>
                <dt>CNAE principal</dt><dd>{{ $tenant->cnae_code ? preg_replace('/^(\d{4})(\d)(\d{2})$/', '$1-$2/$3', $tenant->cnae_code) : '—' }}@if ($tenant->cnae_description) · {{ $tenant->cnae_description }}@endif</dd>
                <dt>Simples Nacional</dt><dd>{{ match ($registry['simples']['opted'] ?? null) { true => 'optante'.(($registry['simples']['since'] ?? null) ? ' desde '.F::date($registry['simples']['since']) : ''), false => 'não optante', default => 'não informado' } }}</dd>
                <dt>MEI</dt><dd>{{ match ($registry['mei']['opted'] ?? null) { true => 'optante', false => 'não', default => 'não informado' } }}</dd>
                <dt>ECF</dt><dd>{{ collect($registry['declared_taxation'] ?? [])->map(fn ($y) => $y['year'].': '.mb_strtolower($y['form']))->implode('; ') ?: 'nenhuma publicada' }}</dd>
                <dt>Consulta</dt><dd>{{ F::date(substr($registry['consulted_at'], 0, 10)) }} · {{ $registry['source'] ?? 'Receita Federal via BrasilAPI' }}</dd>
            </dl>
        @else
            <p class="muted m-0">Ainda não consultada. Use "Consultar a Receita Federal" para trazer a situação, o CNAE e a opção pelo Simples/MEI.</p>
        @endif
    </section>
</div>

<h2 class="mb-3 mt-8">Plano, limites e uso</h2>
@include('web.partials.plan-usage', ['tenant' => $tenant, 'usage' => $usage])
<p class="muted mt-2">Custo estimado de IA neste mês (extração e triagem dos documentos): {{ F::usd($usage['ai_cost_month']) }}. Para mudar de plano, fale com o suporte do Equilibra.gov.</p>

<h2 class="mb-3 mt-8">Histórico da empresa</h2>
<p class="muted">Cadastro, plano, perfil fiscal, convites, perfis, pleitos e acessos da plataforma ("entrar como").</p>
@include('web.partials.audit', ['history' => $history])
@endsection
