@php use App\Support\ReportFormat as F; @endphp
@extends('web.layout')
@section('title', 'Clientes')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Módulo ADM · plataforma</p>
        <h1>Clientes</h1>
        <p class="muted">Órgãos públicos e empresas com acesso ao Equilibra.gov: plano, uso no período e acesso "entrar como" (só visualização, registrado na auditoria do cliente).</p>
    </div>
    <div class="actions"><a class="btn" href="{{ route('admin.tenants.create') }}"><x-icon name="user-plus" /> Novo cliente</a></div>
</div>

<form method="GET" action="{{ route('admin.tenants.index') }}" class="card mb-4 grid gap-3 md:grid-cols-[2fr_1fr_1fr_1fr_auto] md:items-end" role="search">
    <div class="field m-0"><label for="q">Buscar</label><input id="q" name="q" value="{{ $filters['q'] }}" placeholder="Nome, município ou CNPJ"></div>
    <div class="field m-0"><label for="situacao">Situação</label>
        <select id="situacao" name="situacao"><option value="">Todas</option>@foreach (\App\Enums\SubscriptionStatus::cases() as $s)<option value="{{ $s->value }}" @selected($filters['situacao'] === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
    <div class="field m-0"><label for="tipo">Tipo</label>
        <select id="tipo" name="tipo"><option value="">Todos</option>@foreach (\App\Enums\TenantType::cases() as $t)<option value="{{ $t->value }}" @selected($filters['tipo'] === $t->value)>{{ $t->label() }}</option>@endforeach</select></div>
    <div class="field m-0"><label for="plano">Plano</label>
        <select id="plano" name="plano"><option value="">Todos</option>@foreach (\App\Enums\SubscriptionPlan::cases() as $p)<option value="{{ $p->value }}" @selected($filters['plano'] === $p->value)>{{ $p->label() }}</option>@endforeach</select></div>
    <div class="flex gap-2"><button class="btn" type="submit"><x-icon name="search" /> Filtrar</button>@if (array_filter($filters))<a class="btn ghost" href="{{ route('admin.tenants.index') }}">Limpar</a>@endif</div>
</form>

@if ($tenants->isEmpty())
    <x-empty-state icon="building-2" title="Nenhum cliente encontrado" action="Cadastrar cliente" :action-url="route('admin.tenants.create')">
        Ajuste a busca e os filtros, ou cadastre o primeiro cliente.
    </x-empty-state>
@else
    <div class="table-wrap">
        <table class="list" data-testid="lista-clientes">
            <thead><tr><th>Cliente</th><th>Plano</th><th>Situação</th><th class="num">Usuários</th><th class="num">Contratos no ano</th><th class="num">IA no mês</th><th></th></tr></thead>
            <tbody>
            @foreach ($tenants as $t)
                @php $u = $usage[$t->id]; $status = $t->subscriptionStatus(); @endphp
                <tr>
                    <td><a href="{{ route('admin.tenants.show', $t) }}"><strong>{{ $t->legal_name }}</strong></a>
                        <div class="muted">{{ $t->kindLabel() }} · {{ $t->city }}/{{ $t->state->value }} · {{ $t->formattedCnpj() }}</div></td>
                    <td>{{ $t->plan?->label() ?? '—' }}<div class="muted">{{ $t->subscription_ends_on ? 'até '.$t->subscription_ends_on->format('d/m/Y') : 'sem data de fim' }}</div></td>
                    <td><span @class(['badge', 'ok' => $status->value === 'ativo', 'info' => $status->value === 'em_teste', 'bad' => $status->isReadOnly()])>{{ $status->label() }}</span></td>
                    <td @class(['num', 'text-rose-700' => $u['max_users'] !== null && $u['users'] >= $u['max_users']])>{{ $u['users'] }} / {{ $u['max_users'] ?? '∞' }}</td>
                    <td class="num">{{ $u['analyses'] }} / {{ $u['max_analyses'] ?? '∞' }}</td>
                    <td class="num">{{ F::usd($u['ai_cost_month']) }}</td>
                    <td>
                        <div class="flex justify-end gap-2">
                            <form method="POST" action="{{ route('admin.tenants.impersonate', $t) }}">@csrf<button class="btn small secondary" type="submit" title="Entrar como o gestor do cliente (só visualização)"><x-icon name="eye" /> Entrar como</button></form>
                            <a class="btn small ghost" href="{{ route('admin.tenants.edit', $t) }}">Editar</a>
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
