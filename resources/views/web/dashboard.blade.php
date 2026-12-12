@php
    use App\Support\ReportFormat as F;
    $k = $metrics['kpis'];
    $att = $metrics['attention'];
    $progress = $metrics['progress'];
    $empty = $k['registered'] === 0;
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
    $countdown = fn (int $days) => match (true) {
        $days > 1 => 'faltam '.$days.' dias',
        $days === 1 => 'falta 1 dia',
        $days === 0 => 'é hoje',
        default => 'venceu há '.abs($days).' '.(abs($days) === 1 ? 'dia' : 'dias'),
    };
    $chartData = [
        'verdicts' => $metrics['charts']['verdicts'],
        'top' => $metrics['charts']['top_impact'],
        'monthly' => $metrics['charts']['monthly'],
        'regimes' => $metrics['charts']['regimes'],
        'contractUrl' => url('/contratos'),
    ];
@endphp
@extends('web.layout')
@section('title', 'Painel')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Painel</p>
        <h1>Carteira de contratos</h1>
        <p class="muted">{{ $portfolio['public_body']['name'] }}@if ($portfolio['public_body']['cnpj']) · CNPJ {{ $portfolio['public_body']['cnpj'] }}@endif</p>
    </div>
    <div class="actions">
        @can('create', App\Models\ContractDocument::class)<a class="btn" href="{{ route('documents.create') }}" id="acao-enviar"><x-icon name="upload" /> Enviar documentos</a>@endcan
        @unless ($empty)<a class="btn secondary" href="{{ route('portfolio.pdf') }}" target="_blank"><x-icon name="file-down" /> Carteira em PDF</a>@endunless
    </div>
</div>

{{-- KPIs --}}
<section id="kpis" aria-label="Indicadores" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
    @foreach ([
        ['files', 'Contratos cadastrados', $k['registered'], 'rascunhos e conferidos', 'text-brand-700 bg-brand-50', 'kpi-cadastrados'],
        ['circle-check', 'Analisados', $k['analyzed'], 'conferidos com análise', 'text-emerald-700 bg-emerald-50', 'kpi-analisados'],
        ['hourglass', 'Aguardando conferência', $k['awaiting_review'], 'rascunhos vindos da extração', 'text-amber-800 bg-amber-50', 'kpi-aguardando'],
    ] as [$icon, $label, $value, $hint, $tone, $id])
        <div class="card-tight" data-testid="{{ $id }}">
            <div class="flex items-center justify-between"><p class="eyebrow m-0">{{ $label }}</p><span class="grid h-9 w-9 place-items-center rounded-xl {{ $tone }}"><x-icon :name="$icon" /></span></div>
            <p class="m-0 mt-2 font-display text-3xl font-bold text-slate-900">{{ $value }}</p>
            <p class="muted m-0">{{ $hint }}</p>
        </div>
    @endforeach
    <div class="card-tight verdict-reduzir_de_oficio">
        <div class="flex items-center justify-between"><p class="eyebrow m-0">Impacto a reduzir</p><span class="verdict-soft verdict-text grid h-9 w-9 place-items-center rounded-xl"><x-icon name="trending-down" /></span></div>
        <p class="m-0 mt-2 font-display text-2xl font-bold text-slate-900" data-testid="soma-reduzir_de_oficio">{{ F::money($k['reduction_amount'], true) }}</p>
        <p class="muted m-0">{{ $plural($k['reduction_count'], 'contrato', 'contratos') }} para reduzir de ofício</p>
    </div>
    <div class="card-tight verdict-aguardar_pedido">
        <div class="flex items-center justify-between"><p class="eyebrow m-0">Impacto a aumentar</p><span class="verdict-soft verdict-text grid h-9 w-9 place-items-center rounded-xl"><x-icon name="trending-up" /></span></div>
        <p class="m-0 mt-2 font-display text-2xl font-bold text-slate-900" data-testid="soma-aguardar_pedido">{{ F::money($k['increase_amount'], true) }}</p>
        <p class="muted m-0">{{ $plural($k['increase_count'], 'contrato', 'contratos') }} aguardando pedido</p>
    </div>
    <div class="relative overflow-hidden rounded-2xl bg-ink-850 p-4 text-ink-200 shadow-card">
        <div class="pointer-events-none absolute -right-10 -top-10 h-32 w-32 rounded-full bg-accent-500/30 blur-2xl" aria-hidden="true"></div>
        <div class="relative flex items-center justify-between"><p class="m-0 text-xs font-semibold uppercase tracking-wider text-ink-200">Economia potencial</p><span class="grid h-9 w-9 place-items-center rounded-xl bg-white/10 text-accent-300"><x-icon name="piggy-bank" /></span></div>
        <p class="relative m-0 mt-2 font-display text-2xl font-bold text-white" data-testid="kpi-economia">{{ F::money($k['savings_amount']) }}</p>
        <p class="relative m-0 text-xs text-ink-200">reduções de ofício menos o custo de instrução de {{ F::money($k['instruction_cost']) }} por processo (Acórdão 3.290/2026)</p>
    </div>
</section>

@if ($empty)
    <div class="mt-6">
        <x-empty-state icon="upload" title="Comece pelo primeiro contrato" action="Enviar documentos" :action-url="route('documents.create')">
            Envie o PDF do contrato (e, se tiver, aditivos, planilha de custos e BDI). A IA extrai os dados, você confere campo a campo e o sistema calcula o impacto da reforma tributária e da jornada. Os gráficos aparecem aqui assim que houver contratos analisados.
        </x-empty-state>
    </div>
@endif

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    {{-- Charts --}}
    @unless ($empty)
    <section class="grid gap-6 md:grid-cols-2 xl:col-span-2" aria-label="Gráficos da carteira">
        <figure class="card m-0" id="grafico-vereditos">
            <figcaption class="card-title"><x-icon name="chart-pie" class="h-5 w-5 text-brand-700" /> Contratos por veredito</figcaption>
            <div class="relative mx-auto h-56 max-w-xs"><canvas id="chart-verdicts" role="img" aria-label="Rosca com a quantidade de contratos em cada veredito; os números estão na legenda e na tabela."></canvas></div>
            <ul class="mt-4 grid grid-cols-2 gap-2 text-sm">
                @foreach ($metrics['charts']['verdicts'] as $v)
                    <li class="verdict-{{ $v['category'] }} flex items-center gap-2"><span class="verdict-bar h-2.5 w-2.5 shrink-0 rounded-full"></span><span class="truncate">{{ $v['label'] }}</span><strong class="ml-auto tabular-nums">{{ $v['count'] }}</strong></li>
                @endforeach
            </ul>
        </figure>

        <figure class="card m-0">
            <figcaption class="card-title"><x-icon name="chart-column" class="h-5 w-5 text-brand-700" /> Impacto em R$ por contrato (10 maiores)</figcaption>
            @if ($metrics['charts']['top_impact'] === [])
                <p class="muted">Nenhum contrato com redução de ofício ou aumento a pedir ainda.</p>
            @else
                <ul class="m-0 mb-3 flex list-none flex-wrap gap-x-4 gap-y-1 p-0 text-sm" aria-label="Legenda">
                    <li class="verdict-reduzir_de_oficio flex items-center gap-2"><span class="verdict-bar h-2.5 w-2.5 rounded-full"></span>Reduzir de ofício</li>
                    <li class="verdict-aguardar_pedido flex items-center gap-2"><span class="verdict-bar h-2.5 w-2.5 rounded-full"></span>Aguardar pedido</li>
                </ul>
                <div class="relative h-64"><canvas id="chart-top" role="img" aria-label="Barras horizontais com o impacto em reais dos maiores contratos; valores na tabela abaixo."></canvas></div>
                <details class="mt-3 text-sm"><summary class="font-medium text-brand-700">Ver os dados em tabela</summary>
                    <table class="mt-2 w-full text-sm"><thead><tr><th class="text-left">Contrato</th><th class="text-left">Veredito</th><th class="text-right">Impacto</th></tr></thead><tbody>
                        @foreach ($metrics['charts']['top_impact'] as $row)<tr><td><a href="{{ route('contracts.show', $row['contract_id']) }}">{{ $row['label'] }}</a></td><td>{{ \App\Enums\ReportCategory::from($row['category'])->label() }}</td><td class="num">{{ F::money($row['amount'], true) }}</td></tr>@endforeach
                    </tbody></table>
                </details>
            @endif
        </figure>

        <figure class="card m-0">
            <figcaption class="card-title"><x-icon name="calendar-clock" class="h-5 w-5 text-brand-700" /> Contratos analisados por mês</figcaption>
            <div class="relative h-56"><canvas id="chart-monthly" role="img" aria-label="Linha com a quantidade de contratos analisados em cada um dos últimos 12 meses; valores na tabela abaixo."></canvas></div>
            <details class="mt-3 text-sm"><summary class="font-medium text-brand-700">Ver os dados em tabela</summary>
                <table class="mt-2 w-full text-sm"><tbody>@foreach ($metrics['charts']['monthly'] as $m)<tr><td>{{ $m['label'] }}</td><td class="num">{{ $m['count'] }}</td></tr>@endforeach</tbody></table>
            </details>
        </figure>

        <figure class="card m-0">
            <figcaption class="card-title"><x-icon name="landmark" class="h-5 w-5 text-brand-700" /> Contratos conferidos por regime tributário</figcaption>
            @if ($metrics['charts']['regimes'] === [])
                <p class="muted">Nenhum contrato conferido ainda.</p>
            @else
                <div class="relative h-56"><canvas id="chart-regimes" role="img" aria-label="Barras com a quantidade de contratos conferidos por regime tributário da contratada; valores na tabela abaixo."></canvas></div>
                <details class="mt-3 text-sm"><summary class="font-medium text-brand-700">Ver os dados em tabela</summary>
                    <table class="mt-2 w-full text-sm"><tbody>@foreach ($metrics['charts']['regimes'] as $r)<tr><td>{{ $r['label'] }}</td><td class="num">{{ $r['count'] }}</td></tr>@endforeach</tbody></table>
                </details>
            @endif
        </figure>
    </section>
    @endunless

    {{-- Attention + progress --}}
    <aside @class(['space-y-6', 'xl:col-span-3 grid gap-6 md:grid-cols-2 space-y-0' => $empty]) aria-label="Acompanhamento">
        <section class="card" id="atencao" aria-labelledby="atencao-titulo">
            <h2 id="atencao-titulo" class="card-title"><x-icon name="triangle-alert" class="h-5 w-5 text-amber-700" /> Precisa da sua atenção</h2>
            @php $nothing = $att['drafts_total'] === 0 && $att['missing_total'] === 0 && $att['deadlines'] === []; @endphp
            @if ($nothing)
                <p class="muted flex items-center gap-2"><x-icon name="circle-check" class="h-5 w-5 text-emerald-700" /> Nada pendente por enquanto.</p>
            @endif

            @if ($att['deadlines'] !== [])
                <ul class="m-0 list-none space-y-3 p-0">
                    @foreach ($att['deadlines'] as $d)
                        <li class="flex gap-3 rounded-xl border p-3 {{ $d['nature'] === 'legal' ? 'border-rose-200 bg-rose-50/60' : 'border-amber-200 bg-amber-50/60' }}" data-testid="prazo-{{ $d['key'] }}">
                            <div class="grid h-14 w-14 shrink-0 place-items-center rounded-xl bg-white text-center shadow-sm">
                                <span class="font-display text-lg font-bold leading-none text-slate-900">{{ max($d['days'], 0) }}</span>
                                <span class="text-[10px] font-semibold uppercase text-slate-600">{{ $d['days'] === 1 ? 'dia' : 'dias' }}</span>
                            </div>
                            <div class="min-w-0">
                                <p class="m-0 text-sm font-semibold text-slate-900">{{ $d['title'] }}</p>
                                <p class="m-0 text-sm text-slate-700">até {{ F::date($d['date']) }} · <strong>{{ $countdown($d['days']) }}</strong></p>
                                <p class="m-0 text-xs text-slate-600">{{ $d['nature_label'] }}. {{ $d['detail'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($att['drafts_total'] > 0)
                <h3 class="mb-2 mt-5 text-sm">Rascunhos a conferir ({{ $att['drafts_total'] }})</h3>
                <ul class="m-0 list-none divide-y divide-slate-100 p-0">
                    @foreach ($att['drafts'] as $draft)
                        <li class="flex items-center justify-between gap-2 py-2 text-sm">
                            <span>{{ $draft['number'] ?? 'Rascunho #'.$draft['contract_id'] }} <span class="text-slate-600">· {{ $plural($draft['documents'], 'documento', 'documentos') }}</span></span>
                            <a class="btn small" href="{{ route('contracts.review', $draft['contract_id']) }}">Conferir</a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($att['missing_total'] > 0)
                <h3 class="mb-2 mt-5 text-sm">Faltam dados ({{ $att['missing_total'] }})</h3>
                <ul class="m-0 list-none divide-y divide-slate-100 p-0">
                    @foreach ($att['missing'] as $row)
                        <li class="py-2 text-sm"><a href="{{ route('contracts.show', $row['contract_id']) }}" class="font-medium">{{ $row['number'] ?? 'Contrato #'.$row['contract_id'] }}</a>
                            <p class="m-0 text-xs text-slate-600">{{ \Illuminate\Support\Str::limit($row['summary'], 140) }}</p></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card" id="progresso" aria-labelledby="progresso-titulo">
            <div class="flex items-center justify-between gap-3">
                <h2 id="progresso-titulo" class="card-title m-0"><x-icon name="list-checks" class="h-5 w-5 text-brand-700" /> Progresso do órgão</h2>
                <span class="text-sm font-semibold text-slate-700" data-testid="progresso">{{ $progress['done'] }} de {{ $progress['total'] }}</span>
            </div>
            <div class="progress-track mt-3" role="progressbar" aria-label="Passos concluídos" aria-valuemin="0" aria-valuemax="{{ $progress['total'] }}" aria-valuenow="{{ $progress['done'] }}">
                <div class="progress-bar" style="width: {{ $progress['total'] > 0 ? round(100 * $progress['done'] / $progress['total']) : 0 }}%"></div>
            </div>
            <ol class="m-0 mt-4 list-none space-y-3 p-0">
                @foreach ($progress['steps'] as $step)
                    <li class="flex gap-3" data-step="{{ $step['key'] }}" data-done="{{ $step['done'] ? 'sim' : 'nao' }}">
                        <span @class(['mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full', 'bg-emerald-600 text-white' => $step['done'], 'border-2 border-slate-300 text-slate-500' => ! $step['done']])>
                            @if ($step['done'])<x-icon name="check" class="h-3.5 w-3.5" label="Concluído" />@else<span class="sr-only">Pendente</span>@endif
                        </span>
                        <div class="min-w-0 text-sm">
                            @if ($step['done'])<p class="m-0 font-medium text-slate-600 line-through decoration-slate-400">{{ $step['title'] }}</p>
                            @else<a href="{{ route($step['route']) }}" class="font-medium">{{ $step['title'] }}</a>@endif
                            <p class="m-0 text-xs text-slate-600">{{ $step['hint'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
            <a class="mt-4 inline-flex items-center gap-1 text-sm font-medium" href="{{ route('dashboard', ['tour' => 1]) }}"><x-icon name="play" class="h-4 w-4" /> Rever o tour guiado</a>
        </section>
    </aside>
</div>

{{-- Portfolio by group --}}
@unless ($empty)
<section class="mt-10" aria-labelledby="carteira-titulo">
    <h2 id="carteira-titulo" class="text-xl">Carteira por veredito</h2>
    <p class="muted">Ordenados pelo impacto em R$ dentro de cada grupo.</p>
    @foreach ($portfolio['groups'] as $group)
        <div class="verdict-{{ $group['category'] }} mt-6" id="grupo-{{ $group['category'] }}">
            <div class="mb-2 flex flex-wrap items-center gap-3">
                <x-verdict-badge :category="$group['category']" />
                <span class="text-sm font-semibold text-slate-900">{{ $plural($group['count'], 'contrato', 'contratos') }}</span>
                @if (in_array($group['category'], ['reduzir_de_oficio', 'aguardar_pedido'], true))
                    <span class="text-sm text-slate-700">{{ F::money($group['total_impact_amount'], true) }} {{ $group['category'] === 'reduzir_de_oficio' ? 'de redução somada' : 'de aumento somado' }} sobre {{ F::money($group['total_base_value']) }} de saldo</span>
                @endif
            </div>
            <p class="muted mb-3 mt-0">{{ $group['description'] }}</p>
            @if ($group['contracts'] === [])
                <p class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-3 text-sm text-slate-600">Nenhum contrato neste grupo.</p>
            @else
                <div class="table-wrap">
                    <table class="list">
                        <thead><tr>
                            <th>Contrato</th><th>Contratada</th><th>Regime</th><th class="num">Base (saldo)</th>
                            <th class="num">Reforma (%)</th><th class="num">Impacto (R$)</th><th class="num">6x1 (42h)</th><th>Prioridade</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($group['contracts'] as $row)
                            @php $percent = $row['impact_percent'] ?? $row['reference_percent']; @endphp
                            <tr>
                                <td>
                                    <a class="font-semibold" href="{{ route('contracts.show', $row['contract_id']) }}">{{ $row['number'] ?? 'Rascunho #'.$row['contract_id'] }}</a>
                                    @if ($row['status'] === 'rascunho') <span class="badge warn">rascunho</span>@endif
                                    <div class="text-xs text-slate-600">{{ \Illuminate\Support\Str::limit($row['object'] ?? '—', 70) }}</div>
                                </td>
                                <td>{{ $row['supplier'] ?? '—' }}</td>
                                <td>{{ $row['tax_regime_label'] }}</td>
                                <td class="num">{{ F::money($row['base_value']) }}</td>
                                <td class="num">
                                    @if ($percent !== null)
                                        {{ F::percent($percent, 2, true) }}
                                        @if ($row['impact_percent'] === null)<div class="text-xs text-slate-600">só referência</div>@endif
                                    @else — @endif
                                </td>
                                <td class="num font-semibold">{{ $row['impact_amount'] !== null ? F::money($row['impact_amount'], true) : '—' }}</td>
                                <td class="num">{{ $row['labor_increase_percent'] !== null ? F::percent($row['labor_increase_percent'], 2, true) : '—' }}</td>
                                <td>
                                    @if ($row['priority'] === 'prioritario')<span class="badge bad">prioritário</span>
                                    @elseif ($row['priority'] === 'baixa')<span class="badge">baixa</span>
                                    @else <span class="text-slate-500">—</span>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endforeach
    <p class="muted mt-8">{{ $portfolio['disclaimer'] }}</p>
</section>
@endunless
@endsection

@push('scripts')
    @unless ($empty)
        <script type="application/json" id="dashboard-data">@json($chartData)</script>
        <script src="{{ asset('vendor/chartjs/chart.umd.js') }}"></script>
        <script src="{{ asset('js/dashboard.js') }}"></script>
    @endunless
    @if ($tour)
        @include('web.partials.tour')
    @endif
@endpush
