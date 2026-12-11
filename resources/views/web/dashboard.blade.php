@php
    use App\Support\ReportFormat as F;
    $style = ['reduzir_de_oficio' => 'reduce', 'aguardar_pedido' => 'await', 'sem_efeito' => 'none', 'faltam_dados' => 'missing'];
@endphp
@extends('web.layout')
@section('title', 'Painel')
@section('content')
<div class="page-head">
    <div>
        <h1>Carteira de contratos</h1>
        <p class="muted">{{ $portfolio['public_body']['name'] }} @if ($portfolio['public_body']['cnpj'])· CNPJ {{ $portfolio['public_body']['cnpj'] }}@endif — {{ $portfolio['totals']['contracts'] }} contrato(s), ordenados pelo impacto em R$ dentro de cada grupo.</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('documents.create') }}">Enviar documentos</a>
        <a class="btn secondary" href="{{ route('portfolio.pdf') }}" target="_blank">Carteira em PDF</a>
    </div>
</div>

@if ($drafts > 0 || $processing > 0)
    <div class="alert atencao">
        @if ($processing > 0){{ $processing }} documento(s) em extração. @endif
        @if ($drafts > 0)<a href="{{ route('contracts.index', ['status' => 'rascunho']) }}">{{ $drafts }} rascunho(s) aguardando conferência</a>.@endif
    </div>
@endif

<div class="cards">
    @foreach ($portfolio['groups'] as $group)
        <a class="stat {{ $style[$group['category']] }}" href="#grupo-{{ $group['category'] }}" style="color: inherit; text-decoration: none;">
            <div class="label">{{ $group['label'] }}</div>
            <div class="value">{{ $group['count'] }} <small class="unit">{{ $group['count'] === 1 ? 'contrato' : 'contratos' }}</small></div>
            @if (in_array($group['category'], ['reduzir_de_oficio', 'aguardar_pedido'], true))
                <div class="amount" data-testid="soma-{{ $group['category'] }}">{{ F::money($group['total_impact_amount'], true) }}</div>
                <div class="hint">{{ $group['category'] === 'reduzir_de_oficio' ? 'redução somada' : 'aumento somado' }} sobre {{ F::money($group['total_base_value']) }} de saldo</div>
            @else
                <div class="hint">{{ $group['category'] === 'sem_efeito' ? 'Nada a reequilibrar pela reforma tributária.' : 'O relatório diz o que falta.' }}</div>
            @endif
        </a>
    @endforeach
</div>

@foreach ($portfolio['groups'] as $group)
    <h2 id="grupo-{{ $group['category'] }}">{{ $group['label'] }} <small>({{ $group['count'] }})</small></h2>
    <p class="muted">{{ $group['description'] }}</p>
    @if ($group['contracts'] === [])
        <div class="card muted">Nenhum contrato neste grupo.</div>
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
                            <a href="{{ route('contracts.show', $row['contract_id']) }}">{{ $row['number'] ?? 'Rascunho #'.$row['contract_id'] }}</a>
                            @if ($row['status'] === 'rascunho') <span class="badge warn">rascunho</span>@endif
                            <div class="muted">{{ \Illuminate\Support\Str::limit($row['object'] ?? '—', 70) }}</div>
                        </td>
                        <td>{{ $row['supplier'] ?? '—' }}</td>
                        <td>{{ $row['tax_regime_label'] }}</td>
                        <td class="num">{{ F::money($row['base_value']) }}</td>
                        <td class="num">
                            @if ($percent !== null)
                                <span @class(['neg' => str_starts_with($percent, '-'), 'pos' => ! str_starts_with($percent, '-') && $row['impact_percent'] !== null])>{{ F::percent($percent, 2, true) }}</span>
                                @if ($row['impact_percent'] === null)<div class="muted">só referência</div>@endif
                            @else — @endif
                        </td>
                        <td class="num">{{ $row['impact_amount'] !== null ? F::money($row['impact_amount'], true) : '—' }}</td>
                        <td class="num">{{ $row['labor_increase_percent'] !== null ? F::percent($row['labor_increase_percent'], 2, true) : '—' }}</td>
                        <td>
                            @if ($row['priority'] === 'prioritario')<span class="badge bad">prioritário</span>
                            @elseif ($row['priority'] === 'baixa')<span class="badge">baixa</span>
                            @else <span class="muted">—</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endforeach

<p class="muted" style="margin-top: 24px;">{{ $portfolio['disclaimer'] }}</p>
@endsection
