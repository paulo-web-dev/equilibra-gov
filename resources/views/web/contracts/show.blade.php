@php
    use App\Support\ReportFormat as F;
    $icons = ['reduzir_de_oficio' => 'trending-down', 'aguardar_pedido' => 'trending-up', 'sem_efeito' => 'circle-minus', 'faltam_dados' => 'circle-dashed'];
@endphp
@extends('web.layout')
@section('title', 'Contrato '.($contract->number ?? $contract->id))
@section('content')
@php $company = auth()->user()->tenant?->isCompany(); @endphp
<nav aria-label="Trilha" class="mb-2 text-sm"><a href="{{ route('contracts.index') }}">{{ $company ? 'Meus contratos' : 'Contratos' }}</a> <span class="text-slate-500">›</span> <span class="text-slate-700">{{ $contract->number ?? '#'.$contract->id }}</span></nav>
<div class="page-head">
    <div class="min-w-0">
        <h1>Contrato {{ $contract->number ?? '#'.$contract->id }}</h1>
        <p class="muted">{{ $contract->object }}</p>
        @if ($company)<p class="m-0 text-sm text-slate-700" data-testid="contratante"><x-icon name="landmark" class="h-4 w-4" /> Contratante: <strong>{{ $contract->contracting_party_name ?? 'não informado' }}</strong>@if ($contract->contracting_party_cnpj) · CNPJ {{ \App\Support\Cnpj::format($contract->contracting_party_cnpj) }}@endif</p>@endif
    </div>
    <div class="actions">
        @if ($report)
            <a class="btn" href="{{ route('contracts.report', ['contract' => $contract, 'format' => 'pdf']) }}"><x-icon name="file-down" /> Baixar relatório PDF</a>
        @endif
        @can('analyze', $contract)<form method="POST" action="{{ route('contracts.analyze', $contract) }}">@csrf<button class="btn secondary" type="submit"><x-icon name="refresh-cw" /> Refazer análise</button></form>@endcan
    </div>
</div>

@include('web.contracts.partials.stale-analysis')

@if ($company)
    @include('web.contracts.partials.company-data')
@endif

@if (! $report)
    <x-empty-state icon="chart-column" title="Este contrato ainda não tem análise">
        Use "Refazer análise" para rodar o motor com os parâmetros vigentes. O resultado aparece aqui, com o veredito, os cenários Senado e TCU e o relatório completo.
    </x-empty-state>
@else
    @php
        $rec = $report['recommendation'];
        $category = $rec['category'];
        $year = $report['tax_reform']['years'][0] ?? null;
        $scenarios = $year['scenarios'] ?? [];
        $main = ($scenarios['principal']['calculable'] ?? false) ? $scenarios['principal'] : (($scenarios['alternativo']['calculable'] ?? false) ? $scenarios['alternativo'] : null);
        $ww = $report['workweek'] ?? null;
        $base = $report['base'];
    @endphp

    {{-- Verdict --}}
    <section id="veredito" tabindex="-1" aria-labelledby="veredito-titulo"
        class="verdict-{{ $category }} verdict-line relative overflow-hidden rounded-3xl border-2 bg-white shadow-lift outline-none">
        <div class="verdict-soft absolute inset-x-0 top-0 h-full opacity-70" aria-hidden="true"></div>
        <div class="relative grid gap-6 p-6 sm:p-8 lg:grid-cols-[1.3fr_1fr]">
            <div>
                @if (session('just_analyzed'))<p class="badge info mb-3"><x-icon name="sparkles" /> Análise concluída agora</p>@endif
                <p class="eyebrow m-0">{{ $company ? 'Veredito para a sua empresa' : 'Veredito da análise' }}</p>
                <h2 id="veredito-titulo" class="verdict-text mt-1 flex items-center gap-3 text-3xl font-bold sm:text-4xl">
                    <span class="verdict-bar grid h-12 w-12 shrink-0 place-items-center rounded-2xl text-white"><x-icon :name="$icons[$category]" class="h-7 w-7" /></span>
                    {{ $report['contractor_view']['headline'] ?? $rec['category_label'] }}
                </h2>
                <p class="mt-3 text-base text-slate-800">{{ $report['contractor_view']['description'] ?? $report['summary']['who'] }}</p>
                @if ($report['contractor_view']['claim_kind'] ?? null)
                    @php $claimKind = \App\Enums\ClaimKind::from($report['contractor_view']['claim_kind']); @endphp
                    <p class="mt-3"><a class="btn" data-testid="acao-pleito" href="{{ route('claims.show', [$contract, $claimKind->slug()]) }}"><x-icon name="{{ $claimKind === \App\Enums\ClaimKind::Request ? 'file-pen' : 'shield-alert' }}" /> {{ $claimKind === \App\Enums\ClaimKind::Request ? 'Gerar o pedido de reequilíbrio' : 'Preparar a manifestação' }}</a></p>
                @endif
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <span class="badge">{{ $rec['actor_label'] }}</span>
                    @if ($rec['priority'])<span @class(['badge', 'bad' => $rec['priority'] === 'prioritario'])>{{ $rec['priority_label'] }}</span>@endif
                    <span class="text-xs text-slate-600">Análise de {{ F::dateTime($report['meta']['analysis']['created_at'] ?? null) }}</span>
                </div>
            </div>
            <div class="rounded-2xl border border-white/60 bg-white/80 p-5 backdrop-blur">
                @if ($main && ($main['tax_variation']['percent'] ?? null) !== null)
                    <p class="eyebrow m-0">Reforma tributária · {{ $year['year'] }} · {{ $main['source_label'] }}</p>
                    <p class="m-0 mt-1 font-display text-4xl font-bold text-slate-900" data-testid="veredito-percentual">{{ F::percent($main['tax_variation']['percent'], 2, true) }}</p>
                    <p class="m-0 font-display text-xl font-semibold text-slate-800" data-testid="veredito-valor">{{ F::money($main['tax_variation']['amount'], true) }}</p>
                @else
                    <p class="eyebrow m-0">Reforma tributária</p>
                    <p class="m-0 mt-1 font-display text-2xl font-bold text-slate-900">Sem valor calculado</p>
                @endif
                <dl class="mt-3 space-y-1 text-sm">
                    <div><dt class="inline text-slate-600">Base:</dt> <dd class="inline font-semibold text-slate-900">{{ F::money($base['base_value'] ?? $base['amount']) }}</dd> <span class="text-slate-600">· {{ $base['method_label'] ?? $base['description'] ?? '' }}</span></div>
                    <div><dt class="inline text-slate-600">Prazo:</dt> <dd class="inline text-slate-800">{{ $report['summary']['deadline'] }}</dd></div>
                </dl>
            </div>
        </div>
        @if ($base['alert'])<div class="relative border-t border-white/60 px-6 py-3 sm:px-8"><div class="alert atencao m-0"><x-icon name="triangle-alert" /><div>{{ $base['alert'] }}</div></div></div>@endif
    </section>

    {{-- Senado × TCU --}}
    @if ($year)
    <section class="mt-6" aria-labelledby="cenarios-titulo">
        <h2 id="cenarios-titulo" class="mb-3 flex items-center gap-2"><x-icon name="scale" class="h-5 w-5 text-brand-700" /> Reforma tributária em {{ $year['year'] }}: Senado × TCU</h2>
        <div class="grid gap-4 md:grid-cols-2">
            @foreach (['principal', 'alternativo'] as $key)
                @php $s = $scenarios[$key] ?? null; @endphp
                <article class="card" data-testid="cenario-{{ $key }}">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="eyebrow m-0">{{ $s['scenario_label'] ?? ucfirst($key) }}</p>
                            <h3 class="m-0 text-lg">{{ $s['source_label'] ?? ($key === 'principal' ? 'Senado' : 'TCU') }}</h3>
                        </div>
                        @if ($s && ($s['tax_parameter']['normative_status_label'] ?? null))<span class="badge {{ ($s['tax_parameter']['normative_status'] ?? '') === 'vigente' ? 'ok' : 'warn' }}">{{ $s['tax_parameter']['normative_status_label'] }}</span>@endif
                    </div>
                    @if ($s && $s['calculable'])
                        <p class="m-0 mt-3 font-display text-3xl font-bold text-slate-900">{{ F::percent($s['tax_variation']['percent'], 4, true) }}</p>
                        <p class="m-0 text-base font-semibold text-slate-800">{{ F::money($s['tax_variation']['amount'], true) }}</p>
                        <dl class="kv mt-4">
                            <dt>Carga antes (2026)</dt><dd>{{ F::money($s['burden_before']['amount'] ?? null) }} ({{ F::percent($s['burden_before']['rate'] ?? null, 2) }})</dd>
                            <dt>Carga depois</dt><dd>{{ F::money($s['burden_after']['amount'] ?? null) }} ({{ F::percent($s['burden_after']['rate'] ?? null, 2) }})</dd>
                            <dt>Sentido</dt><dd>{{ $s['direction']['label'] ?? '—' }}@if ($s['direction']['legal_basis'] ?? null) <span class="text-slate-600">({{ $s['direction']['legal_basis'] }})</span>@endif</dd>
                            @if (($s['combined']['percent'] ?? null) !== null)<dt>Com a jornada</dt><dd>{{ F::percent($s['combined']['percent'], 4, true) }} ({{ F::money($s['combined']['amount'], true) }})</dd>@endif
                            @if ($s['materials_break_even'] ?? null)<dt>Ponto de virada</dt><dd>{{ F::percent($s['materials_break_even'], 2) }} de materiais</dd>@endif
                        </dl>
                        @if (! $s['applicable'])<p class="badge warn mt-3">Valores só de referência</p>@endif
                    @else
                        <div class="alert error mt-3"><x-icon name="circle-dashed" /><div><strong>Não calculado.</strong>
                            @if ($s && $s['missing'] !== [])<ul class="mt-1 list-disc pl-5">@foreach ($s['missing'] as $m)<li>{{ $m }}</li>@endforeach</ul>@endif
                        </div></div>
                    @endif
                </article>
            @endforeach
        </div>
    </section>
    @endif

    {{-- 6x1 --}}
    <section class="card mt-6" aria-labelledby="jornada-titulo" data-testid="bloco-jornada">
        <h2 id="jornada-titulo" class="card-title"><x-icon name="users" class="h-5 w-5 text-brand-700" /> Jornada: fim da escala 6x1 (EC 141/2026)</h2>
        @if (! $ww)
            <p class="muted m-0">Sem mão de obra informada neste contrato: a jornada não entra na análise.</p>
        @elseif ($ww['not_applicable'] ?? null)
            <div class="alert warn m-0"><x-icon name="info" /><div><strong>{{ \App\Domain\Workweek\EmployeeRequirement::NOT_APPLICABLE }}</strong> {{ trim(\Illuminate\Support\Str::after($ww['not_applicable'], \App\Domain\Workweek\EmployeeRequirement::NOT_APPLICABLE)) }}</div></div>
        @else
            @foreach ($ww['alerts'] ?? [] as $alert)<div class="alert atencao"><x-icon name="triangle-alert" /><div>{{ is_array($alert) ? ($alert['message'] ?? '') : $alert }}</div></div>@endforeach
            @foreach ($ww['missing'] as $m)<div class="alert error"><x-icon name="circle-dashed" /><div><strong>Falta:</strong> {{ $m }}</div></div>@endforeach
            <div class="grid gap-4 md:grid-cols-2">
                @foreach ($ww['stages'] as $st)
                    <div class="rounded-2xl border border-line bg-slate-50 p-4">
                        <p class="eyebrow m-0">A partir de {{ F::date($st['from']) }}</p>
                        <h3 class="m-0 mt-1 text-base">{{ $st['legal_source'] }}</h3>
                        @if ($st['applies'])
                            <p class="m-0 mt-2 font-display text-2xl font-bold text-slate-900">{{ F::money($st['cost_increase'], true) }}</p>
                            <p class="m-0 text-sm text-slate-700">{{ F::percent($st['hours_variation_percent'], 2, true) }} de horas · {{ F::percent($st['price_share_increase_percent'], 2, true) }} do preço · sobre {{ F::money($st['balance']['amount'] ?? null) }} de saldo</p>
                        @else
                            <p class="m-0 mt-2 text-sm text-slate-700">Não se aplica a este contrato.</p>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="muted mb-0 mt-3">Repactuação por termo aditivo até {{ F::date($ww['amendment_deadline']) }} ({{ $ww['amendment_source'] }}).</p>
            @foreach ($ww['notes'] ?? [] as $note)<p class="muted mb-0 mt-1">{{ $note }}</p>@endforeach
        @endif
    </section>

    {{-- Recommendation --}}
    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="card" aria-labelledby="recomendacao-titulo">
            <h2 id="recomendacao-titulo" class="card-title"><x-icon name="shield-check" class="h-5 w-5 text-brand-700" /> Recomendação e rito</h2>
            @foreach ($rec['rationale'] as $line)<p class="text-sm text-slate-800">{{ $line }}</p>@endforeach
            @if ($rec['priority_reason'] ?? null)<p class="text-sm text-slate-700">{{ $rec['priority_reason'] }}</p>@endif
            @if ($rec['steps'] !== [])
                <h3 class="mb-2 mt-4 text-sm">Como prosseguir</h3>
                <ol class="list-decimal space-y-1 pl-5 text-sm text-slate-800">@foreach ($rec['steps'] as $step)<li>{{ $step }}</li>@endforeach</ol>
            @endif
            @if ($rec['documents'] !== [])
                <h3 class="mb-2 mt-4 text-sm">Documentos a pedir à contratada</h3>
                <ul class="list-disc space-y-1 pl-5 text-sm text-slate-800">@foreach ($rec['documents'] as $doc)<li>{{ $doc }}</li>@endforeach</ul>
            @endif
            @foreach ($rec['notes'] as $note)<div class="alert informativo mt-3"><x-icon name="info" /><div>{{ $note }}</div></div>@endforeach
        </section>

        <section class="card" aria-labelledby="passos-titulo">
            <h2 id="passos-titulo" class="card-title"><x-icon name="calendar-clock" class="h-5 w-5 text-brand-700" /> Próximos passos</h2>
            <ul class="checklist">
                @foreach ($rec['next_steps'] as $step)
                    <li>
                        <span class="when">{{ \Illuminate\Support\Str::ucfirst($step['when']) }}<span class="nature">{{ $step['nature_label'] }}</span></span>
                        <span class="text-sm text-slate-800">{{ $step['action'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    {{-- Supplier and documents --}}
    <section class="card mt-6" aria-labelledby="contratada-titulo">
        <h2 id="contratada-titulo" class="card-title"><x-icon name="building-2" class="h-5 w-5 text-brand-700" /> Contratada e documentos</h2>
        <div class="grid gap-6 md:grid-cols-2">
            <dl class="kv">
                <dt>Contratada</dt><dd>{{ $report['header']['supplier']['name'] ?? '—' }}</dd>
                <dt>CNPJ</dt><dd>{{ $report['header']['supplier']['cnpj'] ?? '—' }}</dd>
                <dt>Regime</dt><dd>{{ $report['header']['supplier']['tax_regime_label'] ?? 'Não informado' }}</dd>
                <dt>Receita</dt><dd>{{ $report['header']['registry']['description'] }}</dd>
                <dt>Vigência</dt><dd>{{ F::date($report['header']['contract']['starts_on']) }} a {{ F::date($report['header']['contract']['ends_on']) }}</dd>
            </dl>
            <div>
                @if ($contract->documents->isNotEmpty())
                    <ul class="m-0 list-none space-y-2 p-0">
                        @foreach ($contract->documents as $document)
                            <li class="flex items-center gap-2 text-sm"><x-icon name="file-text" class="h-4 w-4 text-brand-700" /><a href="{{ route('documents.file', $document) }}">{{ $document->original_name }}</a> <span class="text-slate-600">{{ $document->type?->label() ?? 'tipo não identificado' }}</span></li>
                        @endforeach
                    </ul>
                @else
                    <p class="muted m-0">Contrato cadastrado sem documentos.</p>
                @endif
            </div>
        </div>
    </section>

    <section class="mt-8" aria-labelledby="relatorio-titulo">
        <h2 id="relatorio-titulo">Relatório completo</h2>
        <p class="muted">Mesmo conteúdo do PDF: recomendação e rito, impacto nos cenários Senado e TCU, 6x1, dados conferidos e memória de cálculo.</p>
        <iframe class="report-frame" title="Relatório do contrato" src="{{ route('contracts.report', $contract) }}" loading="lazy"></iframe>
    </section>
@endif
@endsection

@if (session('just_analyzed'))
    @push('scripts')<script>document.getElementById('veredito')?.focus({ preventScroll: false });</script>@endpush
@endif
