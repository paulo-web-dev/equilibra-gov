@php
    use App\Support\ReportFormat as F;
    $k = $metrics['kpis'];
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
@endphp
@extends('web.layout')
@section('title', 'Painel')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Painel da empresa</p>
        <h1>Seus contratos com o poder público</h1>
        <p class="muted">{{ $tenant->legal_name }} · CNPJ {{ $tenant->formattedCnpj() }}@if ($tenant->tax_regime) · {{ $tenant->tax_regime->label() }}@endif</p>
    </div>
    <div class="actions">
        @can('create', App\Models\ContractDocument::class)<a class="btn" href="{{ route('documents.create') }}" id="acao-enviar"><x-icon name="upload" /> Enviar contrato</a>@endcan
        <a class="btn secondary" href="{{ route('claims.index') }}"><x-icon name="scale" /> Pleitos e prazos</a>
    </div>
</div>

@if (! $tenant->tax_regime)
    <div class="alert atencao" data-testid="aviso-regime"><x-icon name="triangle-alert" /><div>Regime tributário da empresa não informado: sem ele, o cálculo da carga efetiva não roda. @can('viewAny', App\Models\User::class)Informe-o em <a href="{{ route('company.show') }}">Minha empresa</a>.@else Peça ao gestor da empresa para informá-lo em "Minha empresa".@endcan</div></div>
@endif

<section id="kpis" aria-label="Indicadores" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="card-tight" data-testid="kpi-contratos">
        <div class="flex items-center justify-between"><p class="eyebrow m-0">Contratos</p><span class="grid h-9 w-9 place-items-center rounded-xl bg-brand-50 text-brand-700"><x-icon name="files" /></span></div>
        <p class="m-0 mt-2 font-display text-3xl font-bold text-slate-900">{{ $k['contracts'] }}</p>
        <p class="muted m-0">@if ($drafts) {{ $plural($drafts, 'rascunho', 'rascunhos') }} a conferir @else cadastrados @endif @if ($processing) · {{ $processing }} em extração @endif</p>
    </div>
    <div class="card-tight verdict-aguardar_pedido">
        <div class="flex items-center justify-between"><p class="eyebrow m-0">Valor a pleitear</p><span class="verdict-soft verdict-text grid h-9 w-9 place-items-center rounded-xl"><x-icon name="hand-coins" /></span></div>
        <p class="m-0 mt-2 font-display text-2xl font-bold text-slate-900" data-testid="kpi-a-pleitear">{{ F::money($k['to_request'], true) }}</p>
        <p class="muted m-0">{{ $plural($k['to_request_count'], 'contrato', 'contratos') }} com direito a pedir aumento (art. 376)</p>
    </div>
    <div class="card-tight verdict-reduzir_de_oficio">
        <div class="flex items-center justify-between"><p class="eyebrow m-0">Valor em risco de redução</p><span class="verdict-soft verdict-text grid h-9 w-9 place-items-center rounded-xl"><x-icon name="shield-alert" /></span></div>
        <p class="m-0 mt-2 font-display text-2xl font-bold text-slate-900" data-testid="kpi-em-risco">{{ F::money($k['at_risk']) }}</p>
        <p class="muted m-0">{{ $plural($k['at_risk_count'], 'contrato', 'contratos') }} que o órgão pode reduzir de ofício (art. 375)</p>
    </div>
    <div @class(['card-tight', 'border-rose-200 bg-rose-50' => $k['pressing_deadlines'] > 0])>
        <div class="flex items-center justify-between"><p class="eyebrow m-0">Prazos vencendo</p><span class="grid h-9 w-9 place-items-center rounded-xl bg-amber-50 text-amber-800"><x-icon name="alarm-clock" /></span></div>
        <p class="m-0 mt-2 font-display text-3xl font-bold text-slate-900" data-testid="kpi-prazos">{{ $k['pressing_deadlines'] }}</p>
        <p class="muted m-0">vencidos ou nos próximos 30 dias · {{ $plural($k['filed'], 'pleito protocolado', 'pleitos protocolados') }} em andamento</p>
    </div>
</section>

@if ($k['contracts'] === 0)
    <div class="mt-6">
        <x-empty-state icon="upload" title="Comece pelo primeiro contrato" action="Enviar contrato" :action-url="route('documents.create')">
            Envie o PDF do contrato que a empresa executa (e, se tiver, a planilha de custos e o BDI da proposta). A IA extrai os dados, você confere e o sistema diz se a empresa tem direito a pedir aumento, se o órgão pode reduzir o preço ou se não há efeito, e gera o pedido ou a manifestação.
        </x-empty-state>
    </div>
@else
    @if ($metrics['pressing'] !== [])
        <section class="card mt-6" aria-labelledby="atencao-titulo" id="atencao">
            <h2 id="atencao-titulo" class="card-title"><x-icon name="alarm-clock" class="h-5 w-5 text-rose-700" /> Precisa da sua atenção</h2>
            <ul class="m-0 grid list-none gap-2 p-0 md:grid-cols-2">
                @foreach (array_slice($metrics['pressing'], 0, 6) as $d)
                    <a href="{{ route('claims.show', [$d['contract_id'], $d['kind_slug']]) }}" class="block no-underline">@include('web.claims._deadline', ['d' => [...$d, 'label' => 'Contrato '.$d['number'].' · '.$d['label']]])</a>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="mt-6" aria-labelledby="carteira-titulo">
        <h2 id="carteira-titulo" class="mb-3">Contratos por veredito</h2>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            @foreach ($metrics['groups'] as $group)
                <article class="card-tight verdict-{{ $group['category'] }} verdict-line border-l-4" data-testid="grupo-{{ $group['category'] }}">
                    <p class="eyebrow m-0">{{ $group['label'] }}</p>
                    <p class="m-0 mt-1 font-display text-2xl font-bold text-slate-900">{{ $group['count'] }}</p>
                    <p class="muted m-0 text-xs">{{ $group['description'] }}</p>
                    <ul class="m-0 mt-2 list-none space-y-1 p-0 text-sm">
                        @foreach (array_slice($group['contracts'], 0, 4) as $row)
                            <li><a href="{{ route('contracts.show', $row['contract_id']) }}">{{ $row['number'] }}</a> <span class="text-slate-600">· {{ \Illuminate\Support\Str::limit($row['contracting_party'] ?? $row['object'], 40) }}</span></li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </div>
    </section>

    @if ($metrics['follow_up'] !== [])
        <section class="mt-6" aria-labelledby="pleitos-titulo">
            <h2 id="pleitos-titulo" class="mb-3">Pleitos e defesas</h2>
            @include('web.claims._table', ['rows' => $metrics['follow_up']])
        </section>
    @endif
@endif
@endsection
