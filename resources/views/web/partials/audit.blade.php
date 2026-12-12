@php
    $fieldLabels = [
        'type' => 'Tipo de cliente', 'subtype' => 'Tipo do órgão', 'sphere' => 'Esfera', 'legal_name' => 'Nome', 'cnpj' => 'CNPJ',
        'city' => 'Município', 'state' => 'UF', 'ibge_city_code' => 'Código IBGE', 'population' => 'População',
        'plan' => 'Plano', 'max_users' => 'Máximo de usuários', 'max_analyses_per_year' => 'Contratos analisados por ano',
        'subscription_starts_on' => 'Início da assinatura', 'subscription_ends_on' => 'Fim da assinatura', 'subscription_status' => 'Situação', 'role' => 'Perfil',
    ];
    $show = fn ($v) => $v === null || $v === '' ? '—' : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : (string) $v);
@endphp
@if ($history->isEmpty())
    <p class="muted">Nenhum registro ainda.</p>
@else
    <div class="table-wrap">
        <table class="list" data-testid="auditoria">
            <thead><tr><th>Quando</th><th>Quem</th><th>O quê</th><th>Detalhe</th></tr></thead>
            <tbody>
            @foreach ($history as $entry)
                <tr>
                    <td class="whitespace-nowrap">{{ $entry->created_at?->format('d/m/Y H:i') }}</td>
                    <td>{{ $entry->user?->name ?? 'Sistema' }}
                        @if ($entry->user)<div class="muted">{{ $entry->user->role->label() }}</div>@endif
                        @if ($entry->impersonator)<div class="muted">via {{ $entry->impersonator->name }} (entrar como)</div>@endif
                    </td>
                    <td><span class="badge info">{{ $entry->action->label() }}</span></td>
                    <td>{{ $entry->description }}
                        @if ($entry->changes)
                            <ul class="muted m-0 mt-1 list-disc pl-5 text-xs">
                                @foreach ($entry->changes as $field => $change)
                                    <li>{{ $fieldLabels[$field] ?? $field }}: {{ $show($change['from'] ?? null) }} → {{ $show($change['to'] ?? null) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
