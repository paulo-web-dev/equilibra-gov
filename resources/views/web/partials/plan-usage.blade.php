{{-- Plan, limits, use and subscription of a client ($tenant, $usage). --}}
@php
    $status = $tenant->subscriptionStatus();
    $bar = function (int $used, ?int $max) {
        if ($max === null || $max === 0) return null;
        return min(100, (int) round($used * 100 / $max));
    };
    $usersPct = $bar($usage['users'], $usage['max_users']);
    $analysesPct = $bar($usage['analyses'], $usage['max_analyses']);
    $contractsPct = $bar($usage['contracts'] ?? 0, $usage['max_contracts'] ?? null);
    // Business plans limit the contracts registered; public-body plans, the contracts analyzed per year.
    $byContracts = $tenant->isCompany() || ($usage['max_contracts'] ?? null) !== null;
@endphp
<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
    <div class="card-tight">
        <p class="eyebrow m-0">Plano</p>
        <p class="m-0 mt-2 font-display text-lg font-bold text-slate-900">{{ $tenant->plan?->label() ?? 'Não definido' }}</p>
        <p class="muted m-0">@if ($tenant->population) População: {{ number_format($tenant->population, 0, ',', '.') }} hab. @endif</p>
    </div>
    <div class="card-tight" data-testid="uso-plano-usuarios">
        <p class="eyebrow m-0">Usuários</p>
        <p class="m-0 mt-2 font-display text-2xl font-bold text-slate-900">{{ $usage['users'] }} <span class="text-base font-medium text-slate-500">/ {{ $usage['max_users'] ?? 'sem limite' }}</span></p>
        @if ($usersPct !== null)<div class="mt-2 h-2 rounded-full bg-slate-100" role="img" aria-label="{{ $usersPct }}% do limite"><div @class(['h-2 rounded-full', 'bg-brand-600' => $usersPct < 100, 'bg-rose-600' => $usersPct >= 100]) style="width: {{ $usersPct }}%"></div></div>@endif
        <p class="muted m-0 mt-1">ativos e convites pendentes</p>
    </div>
    @if ($byContracts)
    <div class="card-tight" data-testid="uso-plano-contratos">
        <p class="eyebrow m-0">Contratos cadastrados</p>
        <p class="m-0 mt-2 font-display text-2xl font-bold text-slate-900">{{ $usage['contracts'] ?? 0 }} <span class="text-base font-medium text-slate-500">/ {{ $usage['max_contracts'] ?? 'sem limite' }}</span></p>
        @if ($contractsPct !== null)<div class="mt-2 h-2 rounded-full bg-slate-100" role="img" aria-label="{{ $contractsPct }}% do limite"><div @class(['h-2 rounded-full', 'bg-brand-600' => $contractsPct < 100, 'bg-rose-600' => $contractsPct >= 100]) style="width: {{ $contractsPct }}%"></div></div>@endif
        <p class="muted m-0 mt-1">rascunhos incluídos</p>
    </div>
    @else
    <div class="card-tight" data-testid="uso-plano-analises">
        <p class="eyebrow m-0">Contratos analisados em {{ $usage['year'] }}</p>
        <p class="m-0 mt-2 font-display text-2xl font-bold text-slate-900">{{ $usage['analyses'] }} <span class="text-base font-medium text-slate-500">/ {{ $usage['max_analyses'] ?? 'sem limite' }}</span></p>
        @if ($analysesPct !== null)<div class="mt-2 h-2 rounded-full bg-slate-100" role="img" aria-label="{{ $analysesPct }}% do limite"><div @class(['h-2 rounded-full', 'bg-brand-600' => $analysesPct < 100, 'bg-rose-600' => $analysesPct >= 100]) style="width: {{ $analysesPct }}%"></div></div>@endif
        <p class="muted m-0 mt-1">reanalisar um contrato já contado não consome o limite</p>
    </div>
    @endif
    <div class="card-tight">
        <p class="eyebrow m-0">Assinatura</p>
        <p class="m-0 mt-2"><span @class(['badge', 'ok' => $status->value === 'ativo', 'info' => $status->value === 'em_teste', 'bad' => $status->isReadOnly()]) data-testid="situacao-assinatura">{{ $status->label() }}</span></p>
        <p class="muted m-0 mt-1">
            {{ $tenant->subscription_starts_on?->format('d/m/Y') ?? '—' }} a {{ $tenant->subscription_ends_on?->format('d/m/Y') ?? 'sem data de fim' }}
        </p>
    </div>
</div>
