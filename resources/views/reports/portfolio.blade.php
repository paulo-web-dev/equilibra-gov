@php use App\Support\ReportFormat as F; @endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>Carteira de contratos — {{ $report['public_body']['name'] }}</title>
@include('reports.partials.style')
</head>
<body>
<div class="header">
    <div class="brand">Equilibra.gov · Relatório consolidado do órgão</div>
    <h1>{{ $report['public_body']['name'] }}</h1>
    <p class="muted">CNPJ {{ $report['public_body']['cnpj'] }} · {{ $report['totals']['contracts'] }} contrato(s) · gerado em {{ F::dateTime($report['meta']['generated_at']) }}</p>
</div>

<table class="grid">
    <thead><tr><th>Grupo</th><th class="num">Contratos</th><th class="num">Base (saldo ou valor global)</th><th class="num">Impacto tributário</th></tr></thead>
    <tbody>
    @foreach ($report['groups'] as $g)
        <tr class="cat-{{ $g['category'] }}"><th>{{ $g['label'] }}</th><td class="num">{{ $g['count'] }}</td><td class="num">{{ F::money($g['total_base_value']) }}</td>
            <td class="num">{{ in_array($g['category'], ['reduzir_de_oficio', 'aguardar_pedido'], true) ? F::money($g['total_impact_amount'], true) : '—' }}</td></tr>
    @endforeach
    </tbody>
</table>

@foreach ($report['groups'] as $g)
    <h2>{{ $g['label'] }} ({{ $g['count'] }})</h2>
    <p class="muted">{{ $g['description'] }}</p>
    @if ($g['contracts'] === [])
        <p class="muted">Nenhum contrato neste grupo.</p>
    @else
        <table class="grid small">
            <thead><tr><th>Contrato</th><th>Contratada</th><th>Regime</th><th class="num">Base</th><th class="num">Impacto</th><th>Quem age / prazo</th></tr></thead>
            <tbody>
            @foreach ($g['contracts'] as $c)
                <tr>
                    <td><strong>{{ $c['number'] ?? '#'.$c['contract_id'] }}</strong><br>{{ \Illuminate\Support\Str::limit($c['object'] ?? '', 70) }}@if($c['status'] === 'rascunho')<br><span class="muted">rascunho</span>@endif</td>
                    <td>{{ $c['supplier'] ?? '—' }}</td>
                    <td>{{ $c['tax_regime_label'] }}</td>
                    <td class="num">{{ F::money($c['base_value']) }}</td>
                    <td class="num">
                        @if ($c['impact_amount'] !== null){{ F::money($c['impact_amount'], true) }}<br>{{ F::percent($c['impact_percent'], 4, true) }}
                        @elseif ($c['reference_percent'] !== null)<span class="muted">ref. {{ F::percent($c['reference_percent'], 4, true) }}</span>
                        @else — @endif
                        @if ($c['labor_increase_percent'] !== null)<br><span class="muted">6x1 {{ F::percent($c['labor_increase_percent'], 2, true) }}</span>@endif
                    </td>
                    <td>{{ $c['summary']['who'] }}<br><span class="muted">{{ $c['summary']['deadline'] }}</span>@if($c['priority'] === 'baixa')<br><span class="muted">Prioridade baixa (saldo abaixo de R$ 500 mil)</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endforeach

<div class="disclaimer"><strong>Aviso.</strong> {{ $report['disclaimer'] }}</div>
</body>
</html>
