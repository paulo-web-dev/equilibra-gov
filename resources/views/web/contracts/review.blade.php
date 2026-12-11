@php
    use App\Domain\Extraction\Data\FieldType;
    use App\Enums\ExtractionStatus as S;
    use App\Support\FieldDisplay;
    $longText = ['object', 'adjustment_clause', 'revision_clause', 'risk_matrix_clause'];
    $confidenceBadge = ['alta' => 'ok', 'media' => 'warn', 'baixa' => 'bad'];
@endphp
@extends('web.layout', ['autoRefresh' => $extracting ? 15 : null])
@section('title', 'Conferência do rascunho #'.$contract->id)
@section('content')
<div class="page-head">
    <div>
        <p class="muted"><a href="{{ route('contracts.index') }}">Contratos</a> ›</p>
        <h1>Conferência do rascunho #{{ $contract->id }}</h1>
        <p class="muted">Confira cada campo com o trecho e a página do documento. Corrija o que estiver errado; o valor original da IA e cada alteração ficam registrados. Ao marcar como conferido, a análise roda na hora.</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('documents.create', ['contrato' => $contract->id]) }}">Juntar documento</a>
        <form method="POST" action="{{ route('contracts.enrich', $contract) }}">@csrf<input type="hidden" name="fresh" value="1">
            <button class="btn secondary" type="submit" title="Consulta de novo a Receita Federal (CNPJ, Simples/MEI) e o código IBGE">Refazer consultas (Receita/IBGE)</button>
        </form>
    </div>
</div>

<div class="card">
    <h3 style="margin-top: 0;">Documentos deste rascunho</h3>
    @if ($documents->isEmpty())
        <p class="muted">Nenhum documento.</p>
    @else
        <ul>
            @foreach ($documents as $document)
                <li>
                    <a href="{{ route('documents.file', $document) }}">{{ $document->original_name }}</a>
                    — {{ $document->type?->label() ?? 'tipo a identificar' }}
                    <span @class(['badge', 'ok' => $document->extraction_status === S::Completed, 'bad' => $document->extraction_status === S::Failed, 'info' => in_array($document->extraction_status, [S::Pending, S::Processing, S::Batched], true)])>{{ $document->extraction_status->label() }}</span>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($extracting)<p class="muted"><strong>Extração em andamento:</strong> esta página se atualiza a cada 15 segundos.</p>@endif
</div>

@if ($alerts !== [])
    <h2>Alertas</h2>
    @foreach ($alerts as $alert)
        <div class="alert {{ $alert['level'] ?? '' }}"><strong>{{ $alert['level_label'] ?? 'Atenção' }}:</strong> {{ $alert['message'] }}</div>
    @endforeach
@endif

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
            <button class="btn small secondary" type="button" id="pdf-prev" aria-label="Página anterior">‹</button>
            <span id="pdf-page-label">—</span>
            <button class="btn small secondary" type="button" id="pdf-next" aria-label="Próxima página">›</button>
            <button class="btn small secondary" type="button" id="pdf-zoom-out" aria-label="Diminuir">−</button>
            <button class="btn small secondary" type="button" id="pdf-zoom-in" aria-label="Aumentar">+</button>
        </span>
    </div>
    <p class="viewer-status muted" id="pdf-status" role="status">Clique num campo para ver a página da evidência.</p>
    <div class="viewer-scroll" id="pdf-scroll"><div class="pdf-page" id="pdf-page"><canvas id="pdf-canvas"></canvas><div class="textLayer" id="pdf-text"></div></div></div>
</section>
@endif
<section class="review-fields">
@if ($fields->isEmpty())
    <div class="card">Nenhum campo extraído ainda. Quando a extração terminar, os campos aparecem aqui.</div>
@else
    <p class="legend muted"><span class="dot alta"></span> confiança alta <span class="dot media"></span> média <span class="dot baixa"></span> baixa <span class="dot none"></span> sem confiança (valor do usuário)</p>
    <div class="sticky-bar">
        <div class="inline">
            <strong>{{ $fields->count() - $pending }} de {{ $fields->count() }} campos conferidos</strong>
            @if ($highPending > 0)
                <form method="POST" action="{{ route('contracts.fields.confirm-high', $contract) }}">@csrf
                    <button class="btn small secondary" type="submit">Confirmar os {{ $highPending }} de confiança alta</button>
                </form>
            @endif
            <form method="POST" action="{{ route('contracts.confirm', $contract) }}" style="margin-left: auto;">@csrf
                <button class="btn ok" type="submit" @disabled($pending > 0) title="{{ $pending > 0 ? 'Confira todos os campos antes' : 'Grava o contrato e roda a análise' }}">Marcar como conferido e analisar</button>
            </form>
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
                            <label class="check" style="margin-top: 6px;"><input type="checkbox" name="absent" value="1"> Não consta no documento</label>
                            @if ($error)<p class="error">{{ $error }}</p>@endif
                        </div>
                        <div class="actions">
                            <button class="btn small secondary" type="submit" name="action" value="save">Salvar correção</button>
                            <button class="btn small ok" type="submit" name="action" value="confirm">Confirmar valor atual</button>
                        </div>
                    </div>
                </form>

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
