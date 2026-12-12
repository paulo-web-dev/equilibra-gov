@php
    use App\Domain\Extraction\Data\FieldType;
    use App\Enums\ExtractionStatus as S;
    use App\Support\FieldDisplay;
    $longText = ['object', 'adjustment_clause', 'revision_clause', 'risk_matrix_clause'];
    $confidenceBadge = ['alta' => 'ok', 'media' => 'warn', 'baixa' => 'bad'];
@endphp
@extends('web.layout')
@section('title', 'Conferência do rascunho #'.$contract->id)
@section('content')
<nav aria-label="Trilha" class="mb-2 text-sm"><a href="{{ route('contracts.index') }}">Contratos</a> <span class="text-slate-500">›</span> <span class="text-slate-700">Rascunho #{{ $contract->id }}</span></nav>
<div class="page-head">
    <div>
        <p class="eyebrow">Passo 2 de 4</p>
        <h1>Conferência do rascunho #{{ $contract->id }}</h1>
        <p class="muted">Confira cada campo com o trecho e a página do documento. Corrija o que estiver errado; o valor original da IA e cada alteração ficam registrados. Ao marcar como conferido, a análise roda na hora.</p>
    </div>
    @can('review', $contract)
    <div class="actions">
        <a class="btn secondary" href="{{ route('documents.create', ['contrato' => $contract->id]) }}"><x-icon name="upload" /> Juntar documento</a>
        <form method="POST" action="{{ route('contracts.enrich', $contract) }}">@csrf<input type="hidden" name="fresh" value="1">
            <button class="btn secondary" type="submit" title="Consulta de novo a Receita Federal (CNPJ, Simples/MEI) e o código IBGE"><x-icon name="refresh-cw" /> Refazer consultas (Receita/IBGE)</button>
        </form>
    </div>
    @endcan
</div>
@cannot('review', $contract)
    <div class="alert warn" role="status" data-testid="conferencia-somente-leitura"><x-icon name="lock" /><div>{{ Gate::inspect('review', $contract)->message() }} A conferência abaixo fica só para leitura.</div></div>
@endcannot

@if ($extracting)
    <livewire:extraction-watcher :contract-id="$contract->id" />
@endif

<div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    <section class="card-tight" aria-labelledby="docs-titulo">
        <h2 id="docs-titulo" class="card-title"><x-icon name="files" class="h-5 w-5 text-brand-700" /> Documentos deste rascunho</h2>
        @if ($documents->isEmpty())
            <p class="muted m-0">Nenhum documento. Use "Juntar documento" para enviar o contrato.</p>
        @else
            <ul class="m-0 list-none space-y-2 p-0">
                @foreach ($documents as $document)
                    <li class="flex flex-wrap items-center gap-2 text-sm">
                        <x-icon name="file-text" class="h-4 w-4 text-brand-700" />
                        <a href="{{ route('documents.file', $document) }}">{{ $document->original_name }}</a>
                        <span class="text-slate-600">{{ $document->type?->label() ?? 'tipo a identificar' }}</span>
                        <span @class(['badge', 'ok' => $document->extraction_status === S::Completed, 'bad' => $document->extraction_status === S::Failed, 'info' => in_array($document->extraction_status, [S::Pending, S::Processing, S::Batched], true)])>{{ $document->extraction_status->label() }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($alerts !== [])
        <section class="card-tight" aria-labelledby="alertas-titulo">
            <h2 id="alertas-titulo" class="card-title"><x-icon name="triangle-alert" class="h-5 w-5 text-amber-700" /> Alertas</h2>
            @foreach ($alerts as $alert)
                <div class="alert {{ $alert['level'] ?? '' }}"><x-icon :name="($alert['level'] ?? '') === 'impeditivo' ? 'circle-dashed' : (($alert['level'] ?? '') === 'informativo' ? 'info' : 'triangle-alert')" /><div><strong>{{ $alert['level_label'] ?? 'Atenção' }}:</strong> {{ $alert['message'] }}</div></div>
            @endforeach
        </section>
    @endif
</div>

@php $viewable = $documents->filter(fn ($d) => $d->extraction_status === S::Completed)->values(); @endphp
<div @class(['review-layout', 'no-viewer' => $viewable->isEmpty()])>
@if ($viewable->isNotEmpty())
<section class="viewer" id="pdf-viewer" aria-label="Documento"
    data-pdfjs="{{ asset('vendor/pdfjs/pdf.min.mjs') }}"
    data-worker="{{ asset('vendor/pdfjs/pdf.worker.min.mjs') }}"
    data-cmaps="{{ asset('vendor/pdfjs/cmaps') }}/"
    data-fonts="{{ asset('vendor/pdfjs/standard_fonts') }}/">
    <div class="viewer-toolbar">
        <select id="pdf-doc" aria-label="Documento">
            @foreach ($viewable as $document)
                <option value="{{ $document->id }}" data-url="{{ route('documents.file', $document) }}">{{ $document->original_name }}{{ $document->type ? ' — '.$document->type->label() : '' }}</option>
            @endforeach
        </select>
        <span class="inline">
            <button class="btn small secondary" type="button" id="pdf-prev" aria-label="Página anterior"><x-icon name="chevron-left" /></button>
            <span id="pdf-page-label" class="min-w-[5rem] text-center text-sm tabular-nums text-slate-700">—</span>
            <button class="btn small secondary" type="button" id="pdf-next" aria-label="Próxima página"><x-icon name="chevron-right" /></button>
            <button class="btn small secondary" type="button" id="pdf-zoom-out" aria-label="Diminuir"><x-icon name="zoom-out" /></button>
            <button class="btn small secondary" type="button" id="pdf-zoom-in" aria-label="Aumentar"><x-icon name="zoom-in" /></button>
        </span>
    </div>
    <p class="viewer-status muted" id="pdf-status" role="status">Clique num campo para ver a página da evidência.</p>
    <div class="viewer-scroll" id="pdf-scroll"><div class="pdf-page" id="pdf-page"><canvas id="pdf-canvas"></canvas><div class="textLayer" id="pdf-text"></div></div></div>
</section>
@endif
<section class="review-fields">
@if ($fields->isEmpty())
    <x-empty-state icon="file-search" title="Nenhum campo extraído ainda">Nenhum campo extraído ainda. Quando a extração terminar, os campos aparecem aqui; se o documento foi pulado na triagem, extraia mesmo assim na lista de documentos.</x-empty-state>
@else
    <p class="legend mb-3"><span class="dot alta"></span> confiança alta <span class="dot media"></span> média <span class="dot baixa"></span> baixa <span class="dot none"></span> sem confiança (valor do usuário)</p>
    <div class="sticky-bar">
        <div class="inline">
            <strong class="text-sm text-slate-900">{{ $fields->count() - $pending }} de {{ $fields->count() }} campos conferidos</strong>
            <div class="progress-track w-28" aria-hidden="true"><div class="progress-bar" style="width: {{ $fields->count() > 0 ? round(100 * ($fields->count() - $pending) / $fields->count()) : 0 }}%"></div></div>
            @can('review', $contract)
            @if ($highPending > 0)
                <form method="POST" action="{{ route('contracts.fields.confirm-high', $contract) }}">@csrf
                    <button class="btn small secondary" type="submit"><x-icon name="check" /> Confirmar os {{ $highPending }} de confiança alta</button>
                </form>
            @endif
            <form method="POST" action="{{ route('contracts.confirm', $contract) }}" class="ml-auto">@csrf
                <button class="btn ok" type="submit" @disabled($pending > 0) title="{{ $pending > 0 ? 'Confira todos os campos antes' : 'Grava o contrato e roda a análise' }}"><x-icon name="circle-check" /> Marcar como conferido e analisar</button>
            </form>
            @endcan
        </div>
    </div>

    @foreach ($fields as $field)
        @php
            $definition = $field->definition();
            $reviewed = $field->isReviewed();
            $error = $errors->first('field.'.$field->field);
            $current = old('value') !== null && $error ? old('value') : FieldDisplay::input($definition, $field->value);
        @endphp
        <details id="campo-{{ $field->field }}" @class(['review-field', 'conf-'.($field->confidence?->value ?? 'none'), 'done' => $reviewed]) @if (! $reviewed || $error) open @endif
            data-document="{{ $field->contract_document_id }}" data-page="{{ $field->ai_page }}" data-excerpt="{{ $field->ai_excerpt }}" data-label="{{ $definition->label }}" data-source="{{ $field->source->label() }}">
            <summary>
                <span class="name">{{ $definition->label }}</span>
                <span class="value">{{ FieldDisplay::value($definition, $field->value) }}</span>
                <span class="inline">
                    <span class="badge info">{{ $field->source->label() }}</span>
                    @if ($field->confidence)<span class="badge {{ $confidenceBadge[$field->confidence->value] ?? '' }}">confiança {{ mb_strtolower($field->confidence->label()) }}</span>@endif
                    @if ($reviewed)<span class="badge ok">{{ $field->corrected ? 'corrigido' : 'conferido' }}</span>@else<span class="badge warn">a conferir</span>@endif
                </span>
            </summary>
            <div class="body">
                <div class="evidence">
                    @if ($field->ai_excerpt)
                        <div><q>{{ $field->ai_excerpt }}</q></div>
                        <div class="muted">{{ $field->document?->original_name ?? 'Documento' }}@if ($field->ai_page), página {{ $field->ai_page }}@endif</div>
                    @endif
                    @if ($field->ai_reason)<div class="muted">{{ $field->ai_excerpt ? 'Observação da IA' : 'Motivo' }}: {{ $field->ai_reason }}</div>@endif
                    @if ($field->ai_raw_value)<div class="muted">Texto lido no documento: {{ $field->ai_raw_value }}</div>@endif
                    @if ($field->source_detail)<div class="muted">Origem do valor atual: {{ $field->source_detail }}</div>@endif
                    @if ($field->ai_value !== $field->value)<div class="muted">Valor lido pela IA: {{ FieldDisplay::value($definition, $field->ai_value) }}</div>@endif
                </div>

                @can('review', $contract)
                <form method="POST" action="{{ route('contracts.fields.update', [$contract, $field->field]) }}">
                    @csrf
                    <div class="edit-row">
                        <div>
                            <label for="v-{{ $field->field }}">Valor</label>
                            @if ($definition->type === FieldType::Boolean)
                                <select id="v-{{ $field->field }}" name="value">
                                    <option value="">—</option>
                                    <option value="true" @selected($field->value === 'true')>Sim</option>
                                    <option value="false" @selected($field->value === 'false')>Não</option>
                                </select>
                            @elseif ($definition->type === FieldType::Choice)
                                <select id="v-{{ $field->field }}" name="value">
                                    <option value="">—</option>
                                    @foreach ($definition->choices as $choice)
                                        <option value="{{ $choice }}" @selected($field->value === $choice)>{{ FieldDisplay::choiceLabel($definition, $choice) }}</option>
                                    @endforeach
                                </select>
                            @elseif ($definition->type === FieldType::Date)
                                <input id="v-{{ $field->field }}" type="date" name="value" value="{{ $current }}">
                            @elseif (in_array($field->field, $longText, true))
                                <textarea id="v-{{ $field->field }}" name="value" rows="3">{{ $current }}</textarea>
                            @else
                                <input id="v-{{ $field->field }}" type="text" name="value" value="{{ $current }}"
                                    @if ($definition->type === FieldType::Money) placeholder="ex.: 1.500.000,00" @elseif ($definition->type === FieldType::Percent) placeholder="ex.: 5 ou 3,65" @endif>
                            @endif
                            <label class="check mt-2"><input type="checkbox" name="absent" value="1"> Não consta no documento</label>
                            @if ($error)<p class="error">{{ $error }}</p>@endif
                        </div>
                        <div class="actions">
                            <button class="btn small secondary" type="submit" name="action" value="save">Salvar correção</button>
                            <button class="btn small ok" type="submit" name="action" value="confirm">Confirmar valor atual</button>
                        </div>
                    </div>
                </form>
                @endcan

                @if ($field->revisions->isNotEmpty())
                    <ul class="history">
                        @foreach ($field->revisions as $revision)
                            <li>{{ $revision->created_at?->format('d/m/Y H:i') }} — {{ $revision->source->label() }}{{ $revision->user ? ' ('.$revision->user->name.')' : '' }}:
                                {{ FieldDisplay::value($definition, $revision->previous_value) }} → {{ FieldDisplay::value($definition, $revision->new_value) }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </details>
    @endforeach
@endif
</section>
</div>
@if ($viewable->isNotEmpty())<script type="module" src="{{ asset('js/review-viewer.js') }}"></script>@endif
@endsection
