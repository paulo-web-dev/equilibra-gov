@php
    $labels = [
        'scenario' => 'Cenário', 'description' => 'Descrição', 'valid_from' => 'Início da vigência', 'valid_until' => 'Fim da vigência',
        'cbs_rate' => 'CBS (%)', 'ibs_rate' => 'IBS (%)', 'government_purchase_reducer' => 'Redutor (%)', 'iss_icms_factor' => 'Fator ISS/ICMS (%)',
        'normative_status' => 'Status normativo', 'legal_source' => 'Fonte normativa',
        'ibge_city_code' => 'Código IBGE', 'city' => 'Município', 'state' => 'UF',
        'iss_includes_ibs_cbs' => 'ISS com IBS/CBS na base', 'iss_rule_confirmed' => 'Regra confirmada', 'legal_source' => 'Fonte',
    ];
    $booleans = ['iss_includes_ibs_cbs', 'iss_rule_confirmed'];
    $show = function (string $field, $value) use ($booleans): string {
        if (in_array($field, $booleans, true) && $value !== null) return in_array($value, [true, 1, '1', 'true'], true) ? 'Sim' : 'Não';
        if ($value === null || $value === '') return '—';
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $value)) return \App\Support\ReportFormat::date(substr((string) $value, 0, 10));
        if (preg_match('/^-?\d+\.\d+$/', (string) $value)) return str_replace('.', ',', rtrim(rtrim((string) $value, '0'), '.'));
        return (string) $value;
    };
@endphp
@if ($revisions->isEmpty())
    <p class="muted">Nenhuma alteração registrada.</p>
@else
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Quando</th><th>Quem</th>@if ($showRecord ?? false)<th>Registro</th>@endif<th>Ação</th><th>Campo</th><th>Valor anterior</th><th>Valor novo</th></tr></thead>
            <tbody>
            @foreach ($revisions as $revision)
                @foreach ($revision->changes as $field => $change)
                    <tr>
                        @if ($loop->first)
                            <td rowspan="{{ count($revision->changes) }}">{{ $revision->created_at?->format('d/m/Y H:i') }}</td>
                            <td rowspan="{{ count($revision->changes) }}">{{ $revision->user?->name ?? '—' }}<div class="muted">{{ $revision->user?->email }}</div></td>
                            @if ($showRecord ?? false)<td rowspan="{{ count($revision->changes) }}">#{{ $revision->parameter_id }}</td>@endif
                            <td rowspan="{{ count($revision->changes) }}"><span @class(['badge', 'info' => $revision->action === 'criado', 'warn' => $revision->action === 'alterado'])>{{ $revision->action }}</span></td>
                        @endif
                        <td>{{ $labels[$field] ?? $field }}</td>
                        <td>{{ $show($field, $change['from'] ?? null) }}</td>
                        <td>{{ $show($field, $change['to'] ?? null) }}</td>
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    </div>
@endif
