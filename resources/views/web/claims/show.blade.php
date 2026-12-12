@php
    use App\Support\ReportFormat as F;
    use App\Enums\ClaimKind;
    $isRequest = $claim->kind === ClaimKind::Request;
    $f = $claim->fields;
    $canEdit = auth()->user()->can('claim', $contract);
    $slug = $claim->kind->slug();
    $statusErrors = $errors->getBag('status');
@endphp
@extends('web.layout')
@section('title', $claim->kind->label().' · Contrato '.$contract->number)
@section('content')
<nav aria-label="Trilha" class="mb-2 text-sm"><a href="{{ route('claims.index') }}">Pleitos e prazos</a> <span class="text-slate-500">›</span> <a href="{{ route('contracts.show', $contract) }}">Contrato {{ $contract->number }}</a> <span class="text-slate-500">›</span> <span class="text-slate-700">{{ $claim->kind->label() }}</span></nav>
<div class="page-head">
    <div class="min-w-0">
        <p class="eyebrow">{{ $isRequest ? 'Aumento de carga: LC 214/2025, art. 376' : 'Redução de ofício: LC 214/2025, art. 375' }}</p>
        <h1>{{ $claim->kind->label() }}</h1>
        <p class="muted">Contrato {{ $contract->number }} · {{ $contract->contracting_party_name ?? 'órgão contratante não informado' }}</p>
    </div>
    <div class="actions">
        <a class="btn" data-testid="baixar-docx" href="{{ route('claims.document', [$contract, $slug]) }}"><x-icon name="file-type" /> Baixar DOCX</a>
        <a class="btn secondary" data-testid="baixar-pdf" href="{{ route('claims.document', [$contract, $slug, 'formato' => 'pdf']) }}"><x-icon name="file-down" /> Baixar PDF</a>
    </div>
</div>

<section class="card-tight mb-4 flex flex-wrap items-center gap-x-6 gap-y-2" aria-label="Resumo">
    <span class="badge {{ $claim->status->tone() }}" data-testid="situacao">{{ $claim->status->label() }}</span>
    @if ($claim->protocol_number)<span class="text-sm">Protocolo <strong>{{ $claim->protocol_number }}</strong> em {{ F::date($claim->filed_on?->toDateString()) }}</span>@endif
    <span class="text-sm">Variação ({{ $document['scenario']['label'] }}, {{ $document['scenario']['year'] }}): <strong>{{ F::percent($document['scenario']['percent'], 4, true) }}</strong> · <strong>{{ F::money($document['scenario']['amount'], true) }}</strong> sobre {{ F::money($document['scenario']['base_value']) }}</span>
</section>

@foreach ($document['warnings'] as $warning)
    <div class="alert atencao" data-testid="aviso-documento"><x-icon name="triangle-alert" /><div>{{ $warning }}</div></div>
@endforeach

<div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
    <div class="space-y-6">
        {{-- Deadlines --}}
        <section class="card" aria-labelledby="prazos-titulo">
            <h2 id="prazos-titulo" class="card-title"><x-icon name="alarm-clock" class="h-5 w-5 text-brand-700" /> Prazos</h2>
            <ul class="m-0 list-none space-y-2 p-0" data-testid="prazos">
                @forelse ($deadlines as $deadline)
                    @include('web.claims._deadline', ['d' => $deadline->toArray()])
                @empty
                    <li class="muted">Nenhum prazo em aberto.</li>
                @endforelse
            </ul>
        </section>

        {{-- Follow-up --}}
        <section class="card" aria-labelledby="situacao-titulo">
            <h2 id="situacao-titulo" class="card-title"><x-icon name="clipboard-check" class="h-5 w-5 text-brand-700" /> Acompanhamento</h2>
            @if ($statusErrors->any())<div class="alert impeditivo"><x-icon name="circle-x" /><div>{{ $statusErrors->first() }}</div></div>@endif
            @if ($canEdit)
                <form method="POST" action="{{ route('claims.status', [$contract, $slug]) }}" class="two" x-data="{ status: '{{ old('status', $claim->status->value) }}' }">
                    @csrf @method('PUT')
                    <div class="field">
                        <label for="status">Situação</label>
                        <select id="status" name="status" x-model="status">
                            @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(old('status', $claim->status->value) === $s->value)>{{ $s->label() }}</option>@endforeach
                        </select>
                    </div>
                    <div class="field" x-show="status !== 'a_protocolar'">
                        <label for="protocol_number">Número do protocolo</label>
                        <input id="protocol_number" name="protocol_number" value="{{ old('protocol_number', $claim->protocol_number) }}">
                    </div>
                    <div class="field" x-show="status !== 'a_protocolar'">
                        <label for="filed_on">Data do protocolo</label>
                        <input id="filed_on" type="date" name="filed_on" value="{{ old('filed_on', $claim->filed_on?->toDateString()) }}">
                    </div>
                    <div class="field" x-show="status === 'deferido' || status === 'indeferido'">
                        <label for="decided_on">Data da decisão</label>
                        <input id="decided_on" type="date" name="decided_on" value="{{ old('decided_on', $claim->decided_on?->toDateString()) }}">
                    </div>
                    <div class="field sm:col-span-2">
                        <label for="note">Observação (opcional)</label>
                        <input id="note" name="note" maxlength="1000" placeholder="Ex.: órgão pediu a EFD-Contribuições">
                    </div>
                    <div><button class="btn" type="submit"><x-icon name="check" /> Atualizar situação</button></div>
                </form>
            @endif
            @if ($claim->history !== [])
                <h3 class="mb-2 mt-4 text-sm">Histórico</h3>
                <ol class="m-0 list-none space-y-1 p-0 text-sm" data-testid="historico">
                    @foreach (array_reverse($claim->history) as $event)
                        <li><strong>{{ \App\Enums\ClaimStatus::from($event['status'])->label() }}</strong> · {{ F::dateTime($event['at']) }}@if ($event['user'] ?? null) · {{ $event['user'] }}@endif @if ($event['protocol_number'] ?? null) · protocolo {{ $event['protocol_number'] }}@endif @if ($event['note'] ?? null)<br><span class="text-slate-600">{{ $event['note'] }}</span>@endif</li>
                    @endforeach
                </ol>
            @endif
        </section>

        @if (! $isRequest && $document['points'] !== [])
            <section class="card" aria-labelledby="pontos-titulo">
                <h2 id="pontos-titulo" class="card-title"><x-icon name="shield-alert" class="h-5 w-5 text-brand-700" /> Pontos a contestar</h2>
                <ol class="m-0 space-y-2 pl-5 text-sm" data-testid="pontos">
                    @foreach ($document['points'] as $point)<li><strong>{{ $point['title'] }}.</strong> {{ $point['text'] }}</li>@endforeach
                </ol>
            </section>
        @endif

        {{-- Editable texts + checklist --}}
        <section class="card" aria-labelledby="textos-titulo">
            <h2 id="textos-titulo" class="card-title"><x-icon name="file-pen" class="h-5 w-5 text-brand-700" /> Dados do documento</h2>
            <p class="muted mt-0 text-sm">O texto segue um modelo fixo, preenchido com a análise do contrato. Ajuste os campos abaixo e baixe o documento; confira com o jurídico antes de protocolar.</p>
            @if ($errors->any() && ! $statusErrors->any())<div class="alert impeditivo"><x-icon name="circle-x" /><div>{{ $errors->first() }}</div></div>@endif
            <form method="POST" action="{{ route('claims.update', [$contract, $slug]) }}">
                @csrf @method('PUT')
                <fieldset @disabled(! $canEdit) class="m-0 border-0 p-0">
                    <div class="two">
                        <div class="field"><label for="addressee">Destinatário</label><input id="addressee" name="addressee" value="{{ old('addressee', $f['addressee'] ?? '') }}"></div>
                        <div class="field"><label for="contracting_party">Órgão contratante</label><input id="contracting_party" name="contracting_party" value="{{ old('contracting_party', $f['contracting_party'] ?? '') }}"></div>
                        <div class="field"><label for="process_number">Processo administrativo</label><input id="process_number" name="process_number" value="{{ old('process_number', $f['process_number'] ?? '') }}"></div>
                        <div class="field"><label for="place">Local da assinatura</label><input id="place" name="place" value="{{ old('place', $f['place'] ?? '') }}"></div>
                        <div class="field"><label for="signatory_name">Quem assina</label><input id="signatory_name" name="signatory_name" value="{{ old('signatory_name', $f['signatory_name'] ?? '') }}"></div>
                        <div class="field"><label for="signatory_role">Cargo</label><input id="signatory_role" name="signatory_role" value="{{ old('signatory_role', $f['signatory_role'] ?? '') }}"></div>
                        <div class="field"><label for="signatory_document">CPF (opcional)</label><input id="signatory_document" name="signatory_document" value="{{ old('signatory_document', $f['signatory_document'] ?? '') }}"></div>
                        @if ($isRequest)
                            <div class="field">
                                <label class="flex items-center gap-2"><input type="checkbox" name="provisional_adjustment" value="1" @checked(($f['provisional_adjustment'] ?? '1') === '1')> Pedir ajuste provisório (art. 376, §§ 4º e 5º)</label>
                                <label class="flex items-center gap-2"><input type="checkbox" name="include_labor" value="1" @checked(($f['include_labor'] ?? '1') === '1')> Incluir a repactuação da jornada (6x1)</label>
                            </div>
                        @else
                            <div class="field"><label for="notice_reference">Notificação do órgão (nº)</label><input id="notice_reference" name="notice_reference" value="{{ old('notice_reference', $f['notice_reference'] ?? '') }}"></div>
                            <div class="field"><label for="notified_on">Recebida em</label><input id="notified_on" type="date" name="notified_on" value="{{ old('notified_on', $claim->notified_on?->toDateString()) }}"></div>
                            <div class="field"><label for="response_due_on">Prazo para manifestação</label><input id="response_due_on" type="date" name="response_due_on" value="{{ old('response_due_on', $claim->response_due_on?->toDateString()) }}"><p class="muted m-0 mt-1 text-xs">A LC 214 não fixa prazo: use o da notificação.</p></div>
                            <div class="field"><label for="actual_materials_share">Participação real de materiais (% dos custos diretos)</label><input id="actual_materials_share" name="actual_materials_share" inputmode="decimal" value="{{ old('actual_materials_share', ($f['actual_materials_share'] ?? '') === '' ? '' : str_replace('.', ',', rtrim(rtrim($f['actual_materials_share'], '0'), '.'))) }}"><p class="muted m-0 mt-1 text-xs">Se a sua planilha mostra outro percentual, o documento recalcula a variação com ele.</p></div>
                            <div class="field sm:col-span-2"><label for="credit_notes">Sobre os créditos efetivamente tomados</label><textarea id="credit_notes" name="credit_notes" rows="3" placeholder="Ex.: 40% das compras de materiais são de fornecedores do Simples Nacional.">{{ old('credit_notes', $f['credit_notes'] ?? '') }}</textarea></div>
                        @endif
                        <div class="field sm:col-span-2"><label for="additional_arguments">Argumentos adicionais (opcional)</label><textarea id="additional_arguments" name="additional_arguments" rows="3">{{ old('additional_arguments', $f['additional_arguments'] ?? '') }}</textarea></div>
                    </div>

                    <h3 class="mb-2 mt-2 text-base">{{ $isRequest ? 'Documentos anexos' : 'Checklist de provas' }}</h3>
                    <ul class="m-0 list-none space-y-1 p-0 text-sm" data-testid="checklist">
                        @foreach ($document['checklist'] as $item)
                            <li><label class="flex items-start gap-2"><input type="checkbox" name="proofs_done[]" value="{{ $item['key'] }}" @checked($item['done']) class="mt-1"> <span>{{ $item['label'] }}</span></label></li>
                        @endforeach
                    </ul>
                    <p class="muted text-xs">{{ count(array_filter($document['checklist'], fn ($i) => $i['done'])) }} de {{ count($document['checklist']) }} reunidos.</p>

                    <div class="field mt-3"><label for="notes">Anotações internas (não saem no documento)</label><textarea id="notes" name="notes" rows="2">{{ old('notes', $claim->notes) }}</textarea></div>
                    @if ($canEdit)<button class="btn" type="submit"><x-icon name="check" /> Salvar dados do documento</button>@endif
                </fieldset>
            </form>
        </section>
    </div>

    {{-- Preview --}}
    <section aria-labelledby="previa-titulo">
        <h2 id="previa-titulo" class="mb-3 flex items-center gap-2"><x-icon name="file-text" class="h-5 w-5 text-brand-700" /> Prévia do documento</h2>
        <article class="paper" data-testid="previa">
            @include('claims._blocks', ['blocks' => $document['blocks']])
        </article>
    </section>
</div>
@endsection
