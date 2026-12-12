@extends('web.layout')
@section('title', $tenant->legal_name)
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Módulo ADM · <a href="{{ route('admin.tenants.index') }}">Clientes</a></p>
        <h1>{{ $tenant->legal_name }}</h1>
        <p class="muted">{{ $tenant->kindLabel() }} · CNPJ {{ $tenant->formattedCnpj() }} · {{ $tenant->city }}/{{ $tenant->state->value }}@if ($tenant->ibge_city_code) · IBGE {{ $tenant->ibge_city_code }}@endif</p>
    </div>
    <div class="actions">
        <form method="POST" action="{{ route('admin.tenants.impersonate', $tenant) }}">@csrf<button class="btn secondary" type="submit"><x-icon name="eye" /> Entrar como gestor</button></form>
        <a class="btn" href="{{ route('admin.tenants.edit', $tenant) }}"><x-icon name="settings" /> Editar cadastro e plano</a>
    </div>
</div>

@include('web.partials.plan-usage', ['tenant' => $tenant, 'usage' => $usage])
<p class="muted mt-2">Custo estimado de IA neste mês: {{ \App\Support\ReportFormat::usd($usage['ai_cost_month']) }}.</p>

<h2 class="mb-3 mt-8">Usuários</h2>
<div class="table-wrap">
    <table class="list" data-testid="usuarios-cliente">
        <thead><tr><th>Nome</th><th>Perfil</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        @forelse ($members as $member)
            <tr>
                <td><strong>{{ $member->name }}</strong><div class="muted">{{ $member->email }}</div></td>
                <td>{{ $member->role->label() }}</td>
                <td><span @class(['badge', 'ok' => $member->isActive(), 'warn' => $member->isPendingInvitation() && ! $member->isDeactivated(), 'bad' => $member->isDeactivated()])>{{ $member->statusLabel() }}</span></td>
                <td>
                    <div class="flex justify-end gap-2">
                        @if ($member->isActive())
                            <form method="POST" action="{{ route('admin.tenants.impersonate', $tenant) }}">@csrf<input type="hidden" name="user_id" value="{{ $member->id }}"><button class="btn small secondary" type="submit"><x-icon name="eye" /> Entrar como</button></form>
                        @elseif ($member->isPendingInvitation() && ! $member->isDeactivated())
                            <form method="POST" action="{{ route('admin.tenants.resend', [$tenant, $member->id]) }}">@csrf<button class="btn small secondary" type="submit"><x-icon name="send" /> Reenviar convite</button></form>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Nenhum usuário.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<p class="muted mt-2">"Entrar como" abre o sistema como o usuário vê, só para visualização; início e fim ficam na auditoria do cliente, visível ao gestor em "Meu órgão".</p>

<h2 class="mb-3 mt-8">Auditoria</h2>
@include('web.partials.audit', ['history' => $history])
@endsection
