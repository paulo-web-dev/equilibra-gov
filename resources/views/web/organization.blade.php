@extends('web.layout')
@section('title', 'Meu órgão')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Gestão do órgão</p>
        <h1>{{ $tenant->legal_name }}</h1>
        <p class="muted">{{ $tenant->kindLabel() }} · CNPJ {{ $tenant->formattedCnpj() }} · {{ $tenant->city }}/{{ $tenant->state->value }}</p>
    </div>
    <div class="actions"><a class="btn secondary" href="{{ route('users.index') }}"><x-icon name="users" /> Usuários</a></div>
</div>

<h2 class="mb-3 mt-0">Plano, limites e uso</h2>
@include('web.partials.plan-usage', ['tenant' => $tenant, 'usage' => $usage])
<p class="muted mt-2">Custo estimado de IA neste mês (extração e triagem dos documentos): {{ \App\Support\ReportFormat::usd($usage['ai_cost_month']) }}. Para mudar de plano ou de limites, fale com o suporte do Equilibra.gov.</p>

<h2 class="mb-3 mt-8">Dados cadastrais</h2>
<div class="card">
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            'Nome' => $tenant->legal_name,
            'CNPJ' => $tenant->formattedCnpj(),
            'Tipo de cliente' => $tenant->type->label(),
            'Tipo do órgão' => $tenant->subtype?->label(),
            'Esfera' => $tenant->sphere?->label(),
            'Município/UF' => $tenant->city.'/'.$tenant->state->value,
            'Código IBGE' => $tenant->ibge_city_code,
            'População' => $tenant->population ? number_format($tenant->population, 0, ',', '.').' hab.' : null,
        ] as $label => $value)
            <div><dt class="eyebrow m-0">{{ $label }}</dt><dd class="m-0 mt-1">{{ $value ?? '—' }}</dd></div>
        @endforeach
    </dl>
</div>

<h2 class="mb-3 mt-8">Histórico do órgão</h2>
<p class="muted">Cadastro, plano, convites, perfis e acessos da plataforma ("entrar como") ficam registrados aqui.</p>
@include('web.partials.audit', ['history' => $history])
@endsection
