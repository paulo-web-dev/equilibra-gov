@php
    use App\Support\ReportFormat as F;
    $h = $report['header'];
    $rec = $report['recommendation'];
    $tax = $report['tax_reform'];
    $ww = $report['workweek'];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>Relatório do contrato {{ $h['contract']['number'] }}</title>
@include('reports.partials.style')
</head>
<body>

{{-- (a) Cabeçalho --}}
<div class="header">
    <div class="brand">Equilibra.gov · Relatório do contrato</div>
    <h1>Contrato {{ $h['contract']['number'] ?? '—' }}</h1>
    <table class="kv">
        <tr><th>Órgão</th><td>{{ $h['public_body']['name'] }}@if($h['public_body']['subtype_label']) ({{ $h['public_body']['subtype_label'] }})@endif · CNPJ {{ $h['public_body']['cnpj'] }} · {{ $h['public_body']['city'] }}/{{ $h['public_body']['state'] }}</td></tr>
        <tr><th>Objeto</th><td>{{ $h['contract']['object'] }}</td></tr>
        <tr><th>Categoria</th><td>{{ $h['contract']['category_label'] ?? '—' }}</td></tr>
        <tr><th>Vigência</th><td>{{ F::date($h['contract']['starts_on']) }} a {{ F::date($h['contract']['ends_on']) }} · proposta de {{ F::date($h['contract']['proposal_date']) }}</td></tr>
        <tr><th>Valores</th><td>Global {{ F::money($h['contract']['total_value']) }} · saldo a executar {{ F::money($h['contract']['balance_value']) }}</td></tr>
        <tr><th>Contratada</th><td>{{ $h['supplier']['name'] ?? '—' }} · CNPJ {{ $h['supplier']['cnpj'] ?? '—' }} · {{ $h['supplier']['tax_regime_label'] }}</td></tr>
        <tr><th>Receita Federal</th><td>{{ $h['registry']['description'] }}</td></tr>
    </table>
    <div class="muted">Gerado em {{ F::dateTime($report['meta']['generated_at']) }} a partir da análise de {{ F::dateTime($report['meta']['analysis']['created_at']) }} (rodada {{ substr($report['meta']['analysis']['run_uuid'], 0, 8) }}).</div>
</div>

{{-- (b) Resumo executivo --}}
<div class="summary cat-{{ $rec['category'] }}">
    <div class="tag">{{ $rec['category_label'] }}@if($rec['priority_label']) · {{ $rec['priority_label'] }}@endif</div>
    <p><strong>Quem age:</strong> {{ $report['summary']['who'] }}</p>
    <p><strong>Impacto:</strong> {{ $report['summary']['impact'] }}</p>
    <p><strong>Prazo:</strong> {{ $report['summary']['deadline'] }}</p>
</div>

{{-- (c) Dados conferidos --}}
<h2>1. Dados conferidos</h2>
<table class="grid small">
    <thead><tr><th style="width:30%">Campo</th><th style="width:30%">Valor</th><th>Origem</th></tr></thead>
    <tbody>
    @foreach ($report['reviewed_data'] as $row)
        <tr class="{{ $row['value'] === null ? 'empty' : '' }}">
            <td>{{ $row['label'] }}</td>
            <td>{{ \Illuminate\Support\Str::limit($row['display'], 160) }}</td>
            <td>{{ $row['source_label'] }}@if($row['source_detail']) — {{ \Illuminate\Support\Str::limit($row['source_detail'], 110) }}@endif @if($row['confidence_label'])<span class="muted">(confiança {{ mb_strtolower($row['confidence_label']) }})</span>@endif @if($row['corrected'])<span class="muted">· corrigido</span>@endif</td>
        </tr>
    @endforeach
    </tbody>
</table>

{{-- (d) Reforma tributária --}}
<h2>2. Reforma tributária (IBS/CBS)</h2>
<p class="muted">Base: {{ $tax['base_value_source'] }} de {{ F::money($tax['base_value']) }}. Carga tributária efetiva antes (2026) e depois, com créditos, base do ISS e redutor das compras governamentais (LC 214/2025, art. 374, § 1º).</p>
@foreach ($tax['years'] as $year)
    <h3>Ano de referência {{ $year['year'] }}</h3>
    <table class="grid">
        <thead><tr><th style="width:34%"></th>
        @foreach ($year['scenarios'] as $s)
            <th>{{ $s ? $s['source_label'].' — '.$s['scenario_label'] : '—' }}</th>
        @endforeach
        </tr></thead>
        <tbody>
        @php $rows = [
            'Parâmetros' => fn ($s) => $s['tax_parameter'] ? $s['tax_parameter']['description'].' ('.$s['tax_parameter']['normative_status_label'].')' : '—',
            'Alíquota nas compras governamentais' => fn ($s) => F::percent($s['tax_parameter']['effective_government_rate'] ?? null),
            'Carga antes (2026)' => fn ($s) => F::money($s['burden_before']['amount'] ?? null).' ('.F::percent($s['burden_before']['rate'] ?? null).')',
            'Carga depois' => fn ($s) => F::money($s['burden_after']['amount'] ?? null).' ('.F::percent($s['burden_after']['rate'] ?? null).')',
            'Variação tributária' => fn ($s) => F::percent($s['tax_variation']['percent'] ?? null, 4, true).' ('.F::money($s['tax_variation']['amount'] ?? null, true).')',
            'Valor reequilibrado (só tributos)' => fn ($s) => F::money($s['tax_variation']['new_value'] ?? null),
            'Ponto de virada (materiais)' => fn ($s) => F::percent($s['materials_break_even'] ?? null, 2),
            'Sentido' => fn ($s) => $s['direction']['label'] ?? ($s['calculable'] ? '—' : 'Não calculado'),
        ]; @endphp
        @foreach ($rows as $label => $value)
            <tr><th>{{ $label }}</th>
            @foreach ($year['scenarios'] as $s)
                <td>{{ $s ? $value($s) : '—' }}</td>
            @endforeach
            </tr>
        @endforeach
        @if ($ww)
            <tr><th>Combinado com a jornada</th>
            @foreach ($year['scenarios'] as $s)
                <td>{{ $s && ($s['combined']['percent'] ?? null) !== null ? F::percent($s['combined']['percent'], 4, true).' ('.F::money($s['combined']['amount'], true).')' : '—' }}</td>
            @endforeach
            </tr>
        @endif
        </tbody>
    </table>

    @foreach ($year['scenarios'] as $s)
        @continue(! $s)
        @if ($s['alerts'] !== [] || $s['missing'] !== [])
            <p class="label">Alertas — {{ $s['source_label'] }} ({{ $year['year'] }})</p>
            <ul class="alerts">
                @foreach ($s['missing'] as $m)<li class="lvl-impeditivo"><strong>Falta:</strong> {{ $m }}</li>@endforeach
                @foreach ($s['alerts'] as $a)<li class="lvl-{{ $a['level'] }}"><strong>{{ $a['level_label'] }}:</strong> {{ $a['message'] }}</li>@endforeach
            </ul>
        @endif
    @endforeach

    @foreach ($year['scenarios'] as $s)
        @continue(! $s || $s['memory'] === [])
        <p class="label">Memória de cálculo — {{ $s['source_label'] }} ({{ $year['year'] }})</p>
        <ul class="memory">@foreach ($s['memory'] as $line)<li>{{ $line }}</li>@endforeach</ul>
    @endforeach
@endforeach

{{-- (e) 6x1 --}}
@if ($ww)
<h2>3. Fim da escala 6x1 (EC 141/2026)</h2>
<p>Mão de obra: {{ F::percent($ww['labor_share'], 2) }} do preço ({{ F::money($ww['labor_cost']) }} sobre a base). Jornada da convenção coletiva: {{ $ww['cct_weekly_hours'] ? F::hours($ww['cct_weekly_hours']).'h' : 'não informada' }}; divisor {{ $ww['cct_monthly_divisor'] ? F::hours($ww['cct_monthly_divisor']) : 'não informado' }}. A cobertura dos postos é mantida, sem redução salarial.</p>
@foreach ($ww['missing'] as $m)<p class="lvl-impeditivo"><strong>Falta:</strong> {{ $m }}</p>@endforeach
@foreach ($ww['notes'] as $n)<p class="muted">{{ $n }}</p>@endforeach
@if ($ww['stages'] !== [])
<table class="grid">
    <thead><tr><th>Etapa</th><th>A partir de</th><th>Nova jornada</th><th>Novo divisor</th><th>Horas (sobre a jornada da CCT)</th><th>Custo de mão de obra</th><th>Acréscimo</th><th>% do preço (regime atual)</th></tr></thead>
    <tbody>
    @foreach ($ww['stages'] as $st)
        <tr>
            <td>{{ $st['legal_source'] }}</td>
            <td>{{ F::date($st['from']) }}</td>
            <td>{{ F::hours($st['new_weekly_hours']) }}h</td>
            <td>{{ F::hours($st['new_monthly_divisor']) }}</td>
            <td>{{ F::percent($st['hours_variation_percent'], 4, true) }}</td>
            <td>{{ F::money($st['labor_cost_after']) }}</td>
            <td>{{ F::money($st['cost_increase'], true) }}</td>
            <td>{{ F::percent($st['price_share_increase_percent'], 2, true) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@endif
<p><strong>Prazo do aditivo:</strong> até {{ F::date($ww['amendment_deadline']) }} ({{ $ww['amendment_source'] }}). O acréscimo de mão de obra segue a repactuação (Lei 14.133/2021, art. 135), não os arts. 375/376 da LC 214/2025; no regime novo, ele recebe K, IBS/CBS e ISS (linha "Combinado com a jornada" acima).</p>
@endif

{{-- (f) Recomendação --}}
<h2>{{ $ww ? '4' : '3' }}. Recomendação: como prosseguir</h2>
<p><strong>{{ $rec['actor_label'] }}</strong> — {{ $rec['category_label'] }}.</p>
<ul>@foreach ($rec['rationale'] as $r)<li>{{ $r }}</li>@endforeach</ul>
@if ($rec['priority_reason'])<p class="box">{{ $rec['priority_reason'] }}</p>@endif
@foreach ($rec['notes'] as $n)<p class="box warn">{{ $n }}</p>@endforeach
@if ($rec['steps'] !== [])
    <p class="label">Rito</p>
    <ol>@foreach ($rec['steps'] as $s)<li>{{ $s }}</li>@endforeach</ol>
@endif
@if ($rec['documents'] !== [])
    <p class="label">Documentos a pedir à contratada</p>
    <ul class="check">@foreach ($rec['documents'] as $d)<li>{{ $d }}</li>@endforeach</ul>
@endif

{{-- (g) Premissas e fontes --}}
<h2>{{ $ww ? '5' : '4' }}. Premissas e fontes normativas</h2>
<p class="label">Premissas do cálculo</p>
<ul class="small">@foreach ($report['premises']['assumptions'] as $p)<li>{{ $p }}</li>@endforeach</ul>
<p class="label">Fontes</p>
<ul class="small">@foreach ($report['premises']['sources'] as $p)<li>{{ $p }}</li>@endforeach</ul>

{{-- (h) Aviso --}}
<div class="disclaimer"><strong>Aviso.</strong> {{ $report['disclaimer'] }}</div>

</body>
</html>
