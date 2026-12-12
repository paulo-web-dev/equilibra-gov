@php
    use App\Support\ReportFormat as F;
    $h = $report['header'];
    $rec = $report['recommendation'];
    $tax = $report['tax_reform'];
    $ww = $report['workweek'];
    $base = $report['base'];
    $n = 0;
    $principal = fn (array $year) => $year['scenarios']['principal'] ?? null;
    $alternative = fn (array $year) => $year['scenarios']['alternativo'] ?? null;
    $hasCombined = collect($tax['years'])->contains(fn ($y) => ($y['scenarios']['principal']['combined']['percent'] ?? null) !== null);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>Relatório do contrato {{ $h['contract']['number'] }}</title>
@include('reports.partials.style')
</head>
<body>

{{-- Capa e resumo --}}
<div class="header">
    <div class="brand">Equilibra.gov · Relatório do contrato</div>
    <h1>Contrato {{ $h['contract']['number'] ?? '—' }}</h1>
    <table class="kv">
        <tr><th>{{ ($h['perspective'] ?? 'orgao') === 'contratada' ? 'Órgão contratante' : 'Órgão' }}</th><td>{{ $h['public_body']['name'] }}@if($h['public_body']['subtype_label']) · {{ $h['public_body']['subtype_label'] }}@endif @if($h['public_body']['cnpj']) · CNPJ {{ $h['public_body']['cnpj'] }}@endif @if($h['public_body']['city']) · {{ $h['public_body']['city'] }}/{{ $h['public_body']['state'] }}@endif</td></tr>
        <tr><th>Objeto</th><td>{{ $h['contract']['object'] }}</td></tr>
        <tr><th>Categoria</th><td>{{ $h['contract']['category_label'] ?? '—' }}</td></tr>
        <tr><th>Vigência</th><td>{{ F::date($h['contract']['starts_on']) }} a {{ F::date($h['contract']['ends_on']) }} · proposta de {{ F::date($h['contract']['proposal_date']) }}</td></tr>
        <tr><th>Valor global</th><td>{{ F::money($h['contract']['total_value']) }}</td></tr>
        <tr><th>Base do reequilíbrio</th><td><strong>{{ F::money($base['amount']) }}</strong> — {{ $base['method_label'] }}, a partir de {{ F::date($base['from']) }}<br><span class="muted">{{ $base['calculation'] }}</span></td></tr>
        <tr><th>Contratada</th><td>{{ $h['supplier']['name'] ?? '—' }} · CNPJ {{ $h['supplier']['cnpj'] ?? '—' }} · {{ $h['supplier']['tax_regime_label'] }}</td></tr>
        <tr><th>Receita Federal</th><td>{{ $h['registry']['description'] }}</td></tr>
    </table>
    <div class="muted">Gerado em {{ F::dateTime($report['meta']['generated_at']) }} a partir da análise de {{ F::dateTime($report['meta']['analysis']['created_at']) }} (rodada {{ substr($report['meta']['analysis']['run_uuid'], 0, 8) }}).</div>
</div>

<div class="summary cat-{{ $rec['category'] }}">
    <div class="tag">{{ $rec['category_label'] }}@if($rec['priority_label']) · {{ $rec['priority_label'] }}@endif</div>
    @if ($report['contractor_view'] ?? null)
        <p><strong>Para a sua empresa: {{ $report['contractor_view']['headline'] }}.</strong> {{ $report['contractor_view']['description'] }}</p>
    @endif
    <p><strong>Quem age:</strong> {{ $report['summary']['who'] }}</p>
    <p><strong>Impacto:</strong> {{ $report['summary']['impact'] }}</p>
    <p><strong>Prazo:</strong> {{ $report['summary']['deadline'] }}</p>
</div>

{{-- Recomendação e rito --}}
<h2>{{ ++$n }}. Recomendação e rito</h2>
<p><strong>{{ $rec['actor_label'] }}</strong> — {{ $rec['category_label'] }}.</p>
<ul>@foreach ($rec['rationale'] as $r)<li>{{ $r }}</li>@endforeach</ul>
@if ($rec['priority_reason'])<p class="box">{{ $rec['priority_reason'] }}</p>@endif
@foreach ($rec['notes'] as $note)<p class="box warn">{{ $note }}</p>@endforeach
@if ($rec['steps'] !== [])
    <p class="label">Rito</p>
    <ol>@foreach ($rec['steps'] as $s)<li>{{ $s }}</li>@endforeach</ol>
@endif
@if ($rec['documents'] !== [])
    <p class="label">{{ ($h['perspective'] ?? 'orgao') === 'contratada' ? 'Documentos para instruir o pedido ou a manifestação' : 'Documentos a pedir à contratada' }}</p>
    <ul class="check">@foreach ($rec['documents'] as $d)<li>{{ $d }}</li>@endforeach</ul>
@endif

{{-- Próximos passos --}}
<h2>{{ ++$n }}. Próximos passos</h2>
<table class="grid checklist">
    <thead><tr><th style="width:4%"></th><th style="width:24%">Quando</th><th>O que fazer</th></tr></thead>
    <tbody>
    @foreach ($rec['next_steps'] as $step)
        <tr><td class="box-cell">☐</td><td>{{ \Illuminate\Support\Str::ucfirst($step['when']) }}<br><span class="muted">{{ $step['nature_label'] }}</span></td><td>{{ $step['action'] }}</td></tr>
    @endforeach
    </tbody>
</table>
<p class="muted">Data legal: fixada em lei ou emenda (início da CBS, etapas e aditivo da jornada, pedido durante a vigência). Data do contrato: fim da vigência. Recomendado: data sugerida por este relatório para preparar o processo antes do início da CBS; não é prazo legal.</p>

{{-- Impacto --}}
<h2>{{ ++$n }}. Impacto da reforma tributária (IBS/CBS)</h2>
@if ($base['reference_only'])
    <p class="box warn">Contrato encerrado antes da CBS: não há saldo a executar a partir de {{ F::date($base['from']) }}. Os percentuais abaixo foram calculados sobre o valor global ({{ F::money($tax['base_value']) }}), só como referência para eventual prorrogação.</p>
@else
    <p>Base: {{ $tax['base_value_source'] }}, {{ F::money($tax['base_value']) }}. {{ $base['calculation'] }}</p>
@endif
@if ($base['alert'])<p class="box warn">{{ $base['alert'] }}</p>@endif
<p class="muted">Carga tributária efetiva antes (2026) e depois, com créditos, base do ISS e redutor das compras governamentais (LC 214/2025, art. 374, § 1º). Cenário de referência: Senado; o TCU entra como comparação.</p>
@foreach ($tax['years'] as $year)
    @php $s = $principal($year); $t = $alternative($year); @endphp
    <h3>Ano de referência {{ $year['year'] }} — {{ $s ? $s['source_label'].' ('.mb_strtolower($s['scenario_label']).')' : 'cenário principal' }}</h3>
    @if ($s && ! $s['calculable'])
        <p class="box">Não calculado neste cenário: o motor não estima a carga efetiva sem os dados abaixo (não troca uma alíquota pela outra).</p>
    @elseif ($s)
        <table class="grid">
            <tbody>
            <tr><th style="width:38%">Parâmetros</th><td>{{ $s['tax_parameter'] ? $s['tax_parameter']['description'].' ('.$s['tax_parameter']['normative_status_label'].')' : '—' }}</td></tr>
            <tr><th>Alíquota nas compras governamentais</th><td>{{ F::percent($s['tax_parameter']['effective_government_rate'] ?? null) }}</td></tr>
            <tr><th>Carga antes (2026)</th><td>{{ F::money($s['burden_before']['amount'] ?? null) }} ({{ F::percent($s['burden_before']['rate'] ?? null) }})</td></tr>
            <tr><th>Carga depois</th><td>{{ F::money($s['burden_after']['amount'] ?? null) }} ({{ F::percent($s['burden_after']['rate'] ?? null) }})</td></tr>
            <tr><th>Variação tributária</th><td><strong>{{ F::percent($s['tax_variation']['percent'] ?? null, 4, true) }} ({{ F::money($s['tax_variation']['amount'] ?? null, true) }})</strong></td></tr>
            <tr><th>Valor reequilibrado (só tributos)</th><td>{{ F::money($s['tax_variation']['new_value'] ?? null) }}</td></tr>
            <tr><th>Ponto de virada (materiais)</th><td>{{ F::percent($s['materials_break_even'] ?? null, 2) }}</td></tr>
            <tr><th>Sentido</th><td>{{ $s['direction']['label'] ?? ($s['calculable'] ? '—' : 'Não calculado') }}</td></tr>
            @if ($ww && ($s['combined']['percent'] ?? null) !== null)
                <tr><th>Combinado com a jornada</th><td>{{ F::percent($s['combined']['percent'], 4, true) }} ({{ F::money($s['combined']['amount'], true) }})</td></tr>
            @endif
            </tbody>
        </table>
    @endif
    @if ($t)
        <p class="comparison"><strong>Comparação — {{ $t['source_label'] }}:</strong>
        @if ($t['calculable'] && ($t['tax_variation']['percent'] ?? null) !== null)
            variação {{ F::percent($t['tax_variation']['percent'], 4, true) }} ({{ F::money($t['tax_variation']['amount'], true) }}); carga depois {{ F::money($t['burden_after']['amount'] ?? null) }}; ponto de virada {{ F::percent($t['materials_break_even'] ?? null, 2) }}; {{ mb_strtolower($t['direction']['label'] ?? '—') }}@if ($ww && ($t['combined']['percent'] ?? null) !== null); combinado com a jornada {{ F::percent($t['combined']['percent'], 4, true) }} ({{ F::money($t['combined']['amount'], true) }})@endif. Parâmetros: {{ $t['tax_parameter']['description'] ?? '—' }}.
        @else
            não calculado (ver Anexo B).
        @endif
        </p>
    @endif
    @if ($s && ($s['alerts'] !== [] || $s['missing'] !== []))
        <p class="label">Alertas</p>
        <ul class="alerts">
            @foreach ($s['missing'] as $m)<li class="lvl-impeditivo"><strong>Falta:</strong> {{ $m }}</li>@endforeach
            @foreach ($s['alerts'] as $a)<li class="lvl-{{ $a['level'] }}"><strong>{{ $a['level_label'] }}:</strong> {{ $a['message'] }}</li>@endforeach
        </ul>
    @endif
@endforeach

{{-- 6x1 --}}
@if ($ww)
<h2>{{ ++$n }}. Fim da escala 6x1 (EC 141/2026)</h2>
@if ($ww['not_applicable'] ?? null)
<p class="box" data-testid="jornada-nao-se-aplica"><strong>{{ \App\Domain\Workweek\EmployeeRequirement::NOT_APPLICABLE }}</strong> {{ trim(\Illuminate\Support\Str::after($ww['not_applicable'], \App\Domain\Workweek\EmployeeRequirement::NOT_APPLICABLE)) }} Possui empregado na execução: {{ match ($ww['has_employee'] ?? null) { true => 'sim', false => 'não', default => 'não informado' } }}. A comprovação está na lista de documentos da recomendação; com empregado, a análise é refeita e calcula a repactuação.</p>
@else
<p>Mão de obra: {{ F::percent($ww['labor_share'], 2) }} do preço. Jornada da convenção coletiva: {{ $ww['cct_weekly_hours'] ? F::hours($ww['cct_weekly_hours']).'h' : 'não informada' }}; divisor {{ $ww['cct_monthly_divisor'] ? F::hours($ww['cct_monthly_divisor']) : 'não informado' }}. A cobertura dos postos é mantida, sem redução salarial. O custo de cada etapa incide sobre o saldo a partir da própria data de início, inclusive os dias de 16 a 31/12/2026 na etapa de 42h (o corte em {{ F::date($base['from']) }} vale só para a parte tributária).</p>
@foreach ($ww['missing'] as $m)<p class="lvl-impeditivo"><strong>Falta:</strong> {{ $m }}</p>@endforeach
@foreach ($ww['alerts'] ?? [] as $a)<p class="lvl-{{ $a['level'] }}" data-testid="alerta-jornada"><strong>{{ $a['level_label'] }}:</strong> {{ $a['message'] }}</p>@endforeach
@foreach ($ww['notes'] as $note)<p class="muted">{{ $note }}</p>@endforeach
@if ($ww['stages'] !== [])
<table class="grid">
    <thead><tr><th>Etapa</th><th>A partir de</th><th>Saldo da etapa</th><th>Nova jornada</th><th>Horas (sobre a CCT)</th><th>Mão de obra</th><th>Acréscimo</th><th>% do preço (regime atual)</th></tr></thead>
    <tbody>
    @foreach ($ww['stages'] as $st)
        @if ($st['applies'])
        <tr>
            <td>{{ $st['legal_source'] }}</td>
            <td>{{ F::date($st['from']) }}</td>
            <td>{{ F::money($st['balance']['amount']) }}</td>
            <td>{{ F::hours($st['new_weekly_hours']) }}h (divisor {{ F::hours($st['new_monthly_divisor']) }})</td>
            <td>{{ F::percent($st['hours_variation_percent'], 4, true) }}</td>
            <td>{{ F::money($st['labor_cost']) }}</td>
            <td>{{ F::money($st['cost_increase'], true) }}</td>
            <td>{{ F::percent($st['price_share_increase_percent'], 2, true) }}</td>
        </tr>
        @else
        <tr class="empty"><td>{{ $st['legal_source'] }}</td><td>{{ F::date($st['from']) }}</td><td colspan="6">Não se aplica: {{ $st['reason'] }}</td></tr>
        @endif
    @endforeach
    </tbody>
</table>
@if ($ww['tax_base_reconciliation'] ?? null)<p class="box"><strong>Por que a etapa aparece com dois valores:</strong> {{ $ww['tax_base_reconciliation']['text'] }}</p>@endif
<p class="muted">Saldo de cada etapa: @foreach ($ww['stages'] as $st){{ $st['legal_source'] }}: {{ $st['balance']['calculation'] }} @endforeach</p>
@endif
<p><strong>Prazo do aditivo:</strong> até {{ F::date($ww['amendment_deadline']) }} ({{ $ww['amendment_source'] }}). O acréscimo de mão de obra segue a repactuação (Lei 14.133/2021, art. 135), não os arts. 375/376 da LC 214/2025{{ $hasCombined ? '; no regime novo, ele recebe K, IBS/CBS e ISS (linha "Combinado com a jornada")' : '' }}.</p>
@endif
@endif

{{-- Dados conferidos --}}
<h2>{{ ++$n }}. Dados conferidos</h2>
<p class="muted">Campos preenchidos e os que faltam para a análise; os demais campos vazios (por exemplo, a composição do BDI) não aparecem.</p>
<table class="grid small">
    <thead><tr><th style="width:30%">Campo</th><th style="width:30%">Valor</th><th>Origem</th></tr></thead>
    <tbody>
    @foreach ($report['reviewed_data'] as $row)
        <tr class="{{ $row['missing_for_analysis'] ? 'lacking' : '' }}">
            <td>{{ $row['label'] }}</td>
            <td>{{ \Illuminate\Support\Str::limit($row['display'], 160) }}</td>
            <td>@if ($row['missing_for_analysis'])—@else{{ $row['source_label'] }}@if($row['source_detail']) — {{ \Illuminate\Support\Str::limit($row['source_detail'], 110) }}@endif @if($row['confidence_label'])<span class="muted">(confiança {{ mb_strtolower($row['confidence_label']) }})</span>@endif @if($row['corrected'])<span class="muted">· corrigido</span>@endif @endif</td>
        </tr>
    @endforeach
    </tbody>
</table>

{{-- Anexos --}}
<div class="page-break"></div>
<h2>Anexos</h2>
@php $letter = 'A'; @endphp
@foreach (['principal', 'alternativo'] as $key)
    @foreach ($tax['years'] as $year)
        @php $s = $year['scenarios'][$key] ?? null; @endphp
        @continue(! $s)
        <h3>Anexo {{ $letter++ }} — Memória de cálculo, {{ $s['source_label'] }} ({{ $year['year'] }})</h3>
        <p class="muted">{{ $s['scenario_label'] }} · {{ $s['tax_parameter']['description'] ?? 'parâmetros não encontrados' }}</p>
        @if ($key === 'alternativo' && ($s['alerts'] !== [] || $s['missing'] !== []))
            <ul class="alerts">
                @foreach ($s['missing'] as $m)<li class="lvl-impeditivo"><strong>Falta:</strong> {{ $m }}</li>@endforeach
                @foreach ($s['alerts'] as $a)<li class="lvl-{{ $a['level'] }}"><strong>{{ $a['level_label'] }}:</strong> {{ $a['message'] }}</li>@endforeach
            </ul>
        @endif
        @if ($s['memory'] !== [])
            <ul class="memory">@foreach ($s['memory'] as $line)<li>{{ $line }}</li>@endforeach</ul>
        @else
            <p class="muted">Sem memória de cálculo: cenário não calculado.</p>
        @endif
    @endforeach
@endforeach

<h3>Anexo {{ $letter }} — Premissas e fontes normativas</h3>
@if ($report['premises']['assumptions'] !== [])
<p class="label">Premissas do cálculo</p>
<ul class="small">@foreach ($report['premises']['assumptions'] as $p)<li>{{ $p }}</li>@endforeach</ul>
@endif
<p class="label">Fontes</p>
<ul class="small">@foreach ($report['premises']['sources'] as $p)<li>{{ $p }}</li>@endforeach</ul>

<div class="disclaimer"><strong>Aviso.</strong> {{ $report['disclaimer'] }}</div>

{{-- Responsável --}}
<div class="signature">
    <p class="label">Responsável pela análise</p>
    <table class="sign">
        <tr><th>Nome</th><td></td></tr>
        <tr><th>Cargo</th><td></td></tr>
        <tr><th>Data</th><td></td></tr>
        <tr><th>Assinatura</th><td></td></tr>
    </table>
</div>

</body>
</html>
