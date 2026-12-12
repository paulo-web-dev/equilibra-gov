@php
    $val = fn (string $field, $default = null) => old($field, $default);
    $enumVal = fn ($v) => $v instanceof \BackedEnum ? $v->value : $v;
    $editing = $tenant->exists;
@endphp
@extends('web.layout')
@section('title', $editing ? 'Editar cliente' : 'Novo cliente')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Módulo ADM · <a href="{{ route('admin.tenants.index') }}">Clientes</a></p>
        <h1>{{ $editing ? $tenant->legal_name : 'Novo cliente' }}</h1>
        <p class="muted">{{ $editing ? 'Alterações de cadastro e de plano ficam na auditoria do cliente.' : 'Preencha pelo CNPJ (Receita Federal via BrasilAPI), confira, escolha o plano e informe o gestor: ele recebe o convite por e-mail.' }}</p>
    </div>
</div>

@if (! $editing)
    <form method="GET" action="{{ route('admin.tenants.create') }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <div class="field m-0 min-w-64 flex-1"><label for="lookup-cnpj">CNPJ do cliente</label><input id="lookup-cnpj" name="cnpj" value="{{ request('cnpj') }}" placeholder="00.000.000/0000-00" inputmode="text"></div>
        <button class="btn secondary" type="submit"><x-icon name="search" /> Preencher pela Receita</button>
    </form>
    @if ($lookup)
        <div @class(['alert', 'ok' => $lookup['ok'], 'warn' => ! $lookup['ok']]) role="status" data-testid="consulta-cnpj"><x-icon :name="$lookup['ok'] ? 'circle-check' : 'triangle-alert'" /><div>{{ $lookup['message'] }}</div></div>
    @endif
@endif

@error('tenant')<div class="alert error" role="alert"><x-icon name="triangle-alert" /><div>{{ $message }}</div></div>@enderror

<form method="POST" action="{{ $editing ? route('admin.tenants.update', $tenant) : route('admin.tenants.store') }}" x-data="{ type: '{{ $val('type', $enumVal($tenant->type) ?? 'orgao_publico') }}' }">
    @csrf
    @if ($editing) @method('PUT') @endif

    <section class="card mb-4">
        <h2 class="mt-0">Cadastro</h2>
        <div class="two">
            <div class="field">
                <label for="type">Tipo de cliente</label>
                <select id="type" name="type" x-model="type">
                    @foreach ($types as $t)<option value="{{ $t->value }}">{{ $t->value === 'empresa' ? 'Empresa privada (Módulo Empresário)' : $t->label() }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label for="cnpj">CNPJ</label>
                <input id="cnpj" name="cnpj" value="{{ $val('cnpj', $tenant->cnpj ? \App\Support\Cnpj::format(\App\Support\Cnpj::normalize($tenant->cnpj)) : '') }}" required>
                @error('cnpj')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field md:col-span-2">
                <label for="legal_name">Nome (razão social)</label>
                <input id="legal_name" name="legal_name" value="{{ $val('legal_name', $tenant->legal_name) }}" required maxlength="255">
                @error('legal_name')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field" x-show="type === 'orgao_publico'">
                <label for="sphere">Esfera</label>
                <select id="sphere" name="sphere" :disabled="type !== 'orgao_publico'">
                    @foreach ($spheres as $s)<option value="{{ $s->value }}" @selected($val('sphere', $enumVal($tenant->sphere) ?? 'municipal') === $s->value)>{{ $s->label() }}</option>@endforeach
                </select>
                @error('sphere')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field" x-show="type === 'orgao_publico'">
                <label for="subtype">Tipo do órgão</label>
                <select id="subtype" name="subtype" :disabled="type !== 'orgao_publico'">
                    <option value="">Selecione</option>
                    @foreach ($subtypes as $s)<option value="{{ $s->value }}" @selected($val('subtype', $enumVal($tenant->subtype)) === $s->value)>{{ $s->label() }}</option>@endforeach
                </select>
                @error('subtype')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="city">Município</label>
                <input id="city" name="city" value="{{ $val('city', $tenant->city) }}" required>
                <p class="muted m-0 mt-1 text-xs">O código IBGE é preenchido pela lista do IBGE{{ $tenant->ibge_city_code ? ' (atual: '.$tenant->ibge_city_code.')' : '' }}.</p>
                @error('city')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="state">UF</label>
                <select id="state" name="state" required>
                    <option value="">Selecione</option>
                    @foreach ($states as $s)<option value="{{ $s->value }}" @selected($val('state', $enumVal($tenant->state)) === $s->value)>{{ $s->value }}</option>@endforeach
                </select>
                @error('state')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="population">População (opcional)</label>
                <input id="population" name="population" inputmode="numeric" value="{{ $val('population', $tenant->population) }}">
                <p class="muted m-0 mt-1 text-xs">Sem plano escolhido, a população sugere o plano do município.</p>
                @error('population')<p class="error">{{ $message }}</p>@enderror
            </div>
        </div>
    </section>

    <section class="card mb-4">
        <h2 class="mt-0">Plano, limites e assinatura</h2>
        <div class="two">
            <div class="field">
                <label for="plan">Plano</label>
                <select id="plan" name="plan">
                    <option value="">Sugerir pelo tipo e pela população</option>
                    @foreach (['Órgão público' => \App\Enums\TenantType::PublicBody, 'Empresa privada (Módulo Empresário)' => \App\Enums\TenantType::Company] as $group => $groupType)
                        <optgroup label="{{ $group }}">
                            @foreach (\App\Enums\SubscriptionPlan::forType($groupType) as $p)
                                @continue($p === \App\Enums\SubscriptionPlan::Custom)
                                @php $d = $p->defaultLimits(); @endphp
                                <option value="{{ $p->value }}" @selected($val('plan', $enumVal($tenant->plan)) === $p->value)>{{ $p->label() }} ({{ $d['max_users'] ?? '∞' }} usuários, {{ $d['max_contracts'] !== null ? $d['max_contracts'].' contrato(s)' : ($d['max_analyses_per_year'] ?? '∞').' contratos/ano' }})</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                    <option value="personalizado" @selected($val('plan', $enumVal($tenant->plan)) === 'personalizado')>Personalizado (sem limites padrão; serve aos dois tipos)</option>
                </select>
                <p class="muted m-0 mt-1 text-xs">O plano tem de ser do tipo do cliente: empresa usa os planos Gratuito, Pro ou Terceirização.</p>
                @error('plan')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="subscription_status">Situação</label>
                <select id="subscription_status" name="subscription_status">
                    @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($val('subscription_status', $enumVal($tenant->subscription_status) ?? 'ativo') === $s->value)>{{ $s->label() }}{{ $s->isReadOnly() ? ' (somente leitura)' : '' }}</option>@endforeach
                </select>
                <p class="muted m-0 mt-1 text-xs">Ativo ou em teste com a data de fim vencida passa a "vencido" sozinho.</p>
            </div>
            <div class="field">
                <label for="max_users">Máximo de usuários</label>
                <input id="max_users" name="max_users" inputmode="numeric" value="{{ $val('max_users', $editing ? ($tenant->max_users ?? 'sem_limite') : '') }}" placeholder="vazio = padrão do plano">
                <p class="muted m-0 mt-1 text-xs">Vazio = padrão do plano; <code>sem_limite</code> = sem limite.</p>
                @error('max_users')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="max_analyses_per_year">Contratos analisados por ano</label>
                <input id="max_analyses_per_year" name="max_analyses_per_year" inputmode="numeric" value="{{ $val('max_analyses_per_year', $editing ? ($tenant->max_analyses_per_year ?? 'sem_limite') : '') }}" placeholder="vazio = padrão do plano">
                @error('max_analyses_per_year')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="max_contracts">Contratos cadastrados (limite da conta)</label>
                <input id="max_contracts" name="max_contracts" inputmode="numeric" value="{{ $val('max_contracts', $editing ? ($tenant->max_contracts ?? 'sem_limite') : '') }}" placeholder="vazio = padrão do plano">
                <p class="muted m-0 mt-1 text-xs">Usado nos planos de empresa (Gratuito: 1 contrato). Rascunhos contam.</p>
                @error('max_contracts')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="subscription_starts_on">Início da assinatura</label>
                <input id="subscription_starts_on" type="date" name="subscription_starts_on" value="{{ $val('subscription_starts_on', $tenant->subscription_starts_on?->toDateString()) }}">
                @error('subscription_starts_on')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="subscription_ends_on">Fim da assinatura</label>
                <input id="subscription_ends_on" type="date" name="subscription_ends_on" value="{{ $val('subscription_ends_on', $tenant->subscription_ends_on?->toDateString()) }}">
                @error('subscription_ends_on')<p class="error">{{ $message }}</p>@enderror
            </div>
        </div>
    </section>

    @unless ($editing)
        <section class="card mb-4">
            <h2 class="mt-0">Gestor do cliente</h2>
            <p class="muted">Recebe o convite por e-mail para definir a senha e, depois, convida a equipe do órgão.</p>
            <div class="two">
                <div class="field"><label for="manager_name">Nome do gestor</label><input id="manager_name" name="manager_name" value="{{ $val('manager_name') }}" required>@error('manager_name')<p class="error">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="manager_email">E-mail do gestor</label><input id="manager_email" type="email" name="manager_email" value="{{ $val('manager_email') }}" required>@error('manager_email')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
        </section>
    @endunless

    <div class="flex gap-2">
        <button class="btn" type="submit"><x-icon name="check" /> {{ $editing ? 'Salvar alterações' : 'Cadastrar e enviar convite' }}</button>
        <a class="btn ghost" href="{{ $editing ? route('admin.tenants.show', $tenant) : route('admin.tenants.index') }}">Cancelar</a>
    </div>
</form>
@endsection
