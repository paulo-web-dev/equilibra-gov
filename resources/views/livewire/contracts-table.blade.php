@php use App\Support\ReportFormat as F; @endphp
<div>
    <div class="card-tight mb-4 flex flex-col gap-3 md:flex-row md:items-end" role="search">
        <div class="flex-1">
            <label for="busca" class="sr-only">Buscar</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-500"><x-icon name="search" class="h-4 w-4" /></span>
                <input id="busca" type="search" wire:model.live.debounce.350ms="q" placeholder="Número, objeto ou contratada" class="pl-10">
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3 md:flex">
            <div>
                <label for="situacao" class="sr-only">Situação</label>
                <select id="situacao" wire:model.live="status">
                    <option value="">Todas as situações</option>
                    @foreach (\App\Enums\ContractStatus::cases() as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="veredito" class="sr-only">Veredito</label>
                <select id="veredito" wire:model.live="verdict">
                    <option value="">Todos os vereditos</option>
                    @foreach (\App\Enums\ReportCategory::cases() as $c)<option value="{{ $c->value }}">{{ $c->labelFor(auth()->user()->tenant?->type ?? \App\Enums\TenantType::PublicBody) }}</option>@endforeach
                </select>
            </div>
        </div>
        @if ($filtered)<button type="button" class="btn ghost small self-start md:self-auto" wire:click="clear"><x-icon name="x" /> Limpar</button>@endif
        <span wire:loading class="text-sm text-slate-600" role="status"><x-icon name="loader-circle" class="inline h-4 w-4 animate-spin" /> Atualizando…</span>
    </div>

    @if ($contracts->isEmpty())
        @if ($filtered)
            <x-empty-state icon="search" title="Nenhum contrato encontrado">Nenhum contrato atende à busca ou aos filtros. Tente outro termo ou limpe os filtros.</x-empty-state>
        @else
            <x-empty-state icon="file-text" title="Nenhum contrato ainda" action="Enviar documentos" :action-url="route('documents.create')">
                Nenhum contrato encontrado. Envie o PDF de um contrato para começar: a IA extrai os dados num rascunho, você confere e o sistema analisa.
            </x-empty-state>
        @endif
    @else
        <div class="table-wrap">
            <table class="list">
                <caption class="sr-only">Contratos do órgão</caption>
                <thead><tr><th scope="col">Contrato</th><th scope="col">{{ auth()->user()->tenant?->isCompany() ? 'Órgão contratante' : 'Contratada' }}</th><th scope="col">Situação</th><th scope="col">Veredito</th><th scope="col" class="num">Impacto</th><th scope="col" class="num">Valor global</th><th scope="col">Vigência</th><th scope="col"><span class="sr-only">Ação</span></th></tr></thead>
                <tbody>
                @foreach ($contracts as $contract)
                    @php $row = $verdicts[$contract->id] ?? null; @endphp
                    <tr wire:key="contrato-{{ $contract->id }}">
                        <td class="min-w-[240px]">
                            <strong class="text-slate-900">{{ $contract->number ?? 'Rascunho #'.$contract->id }}</strong>
                            <div class="text-xs text-slate-600">{{ \Illuminate\Support\Str::limit($contract->object ?? 'Objeto ainda não conferido', 80) }}</div>
                            <div class="text-xs text-slate-600">{{ $contract->documents_count }} {{ $contract->documents_count === 1 ? 'documento' : 'documentos' }}</div>
                        </td>
                        <td>{{ auth()->user()->tenant?->isCompany() ? ($contract->contracting_party_name ?? '—') : ($contract->supplier?->legal_name ?? '—') }}</td>
                        <td><span @class(['badge', 'warn' => $contract->isDraft(), 'ok' => ! $contract->isDraft()])>{{ $contract->status->label() }}</span></td>
                        <td>
                            @if ($contract->isDraft())<span class="badge">a conferir</span>
                            @else<x-verdict-badge :category="$row['category'] ?? null" />@endif
                        </td>
                        <td class="num">
                            @if ($row && $row['impact_amount'] !== null)
                                <strong>{{ F::money($row['impact_amount'], true) }}</strong>
                                <div class="text-xs text-slate-600">{{ F::percent($row['impact_percent'], 2, true) }}</div>
                            @else — @endif
                        </td>
                        <td class="num">{{ F::money($contract->total_value) }}</td>
                        <td class="whitespace-nowrap text-sm">{{ $contract->starts_on ? F::date($contract->starts_on->toDateString()) : '—' }} a {{ $contract->ends_on ? F::date($contract->ends_on->toDateString()) : '—' }}</td>
                        <td class="text-right">
                            @if ($contract->isDraft())
                                <a class="btn small" href="{{ route('contracts.review', $contract) }}">Conferir</a>
                            @else
                                <a class="btn small secondary" href="{{ route('contracts.show', $contract) }}">Ver análise</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $contracts->links() }}
    @endif
</div>
