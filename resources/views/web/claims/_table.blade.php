{{-- Contracts that call for a filing ($rows: CompanyDashboardMetrics follow_up). --}}
@php use App\Support\ReportFormat as F; @endphp
<div class="table-wrap">
    <table class="w-full" data-testid="acompanhamento">
        <thead><tr><th class="text-left">Contrato</th><th class="text-left">Órgão contratante</th><th class="text-left">Veredito</th><th class="text-right">Impacto</th><th class="text-left">Situação</th><th class="text-left">Próximo prazo</th><th></th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr data-contract="{{ $row['number'] }}">
                    <td><a href="{{ route('contracts.show', $row['contract_id']) }}">{{ $row['number'] }}</a></td>
                    <td>{{ $row['contracting_party'] ?? '—' }}</td>
                    <td><x-verdict-badge :category="$row['category']" :company="true" /></td>
                    <td class="num">{{ F::money($row['impact_amount'], true) }}<br><span class="text-xs text-slate-600">{{ F::percent($row['impact_percent'], 2, true) }}</span></td>
                    <td><span class="badge {{ $row['claim_status_tone'] }}">{{ $row['claim_status_label'] }}</span>@if ($row['protocol_number'])<br><span class="text-xs text-slate-600">prot. {{ $row['protocol_number'] }}</span>@endif</td>
                    <td>
                        @if ($row['next_deadline'])
                            @php $d = $row['next_deadline']; @endphp
                            <span class="deadline-{{ $d['level'] }} inline-block rounded-lg border px-2 py-0.5 text-xs"><strong>{{ F::date($d['due']) }}</strong> · {{ $d['days_left'] < 0 ? 'vencido' : ($d['days_left'] === 0 ? 'hoje' : $d['days_left'].' dias') }}</span>
                            <br><span class="text-xs text-slate-600">{{ \Illuminate\Support\Str::limit($d['label'], 70) }}</span>
                        @else
                            <span class="text-xs text-slate-600">sem data fixada</span>
                        @endif
                    </td>
                    <td><a class="btn small" href="{{ route('claims.show', [$row['contract_id'], $row['kind_slug']]) }}">{{ $row['claim_status'] === null ? ($row['kind'] === 'pedido_reequilibrio' ? 'Gerar pedido' : 'Preparar manifestação') : 'Abrir' }}</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
