@php
    use App\Enums\ExtractionStatus as S;
    $badge = fn (S $s) => match ($s) { S::Completed => 'ok', S::Failed => 'bad', S::SkippedByTriage, S::Skipped => '', default => 'info' };
@endphp
@extends('web.layout', ['autoRefresh' => $inProgress ? 10 : null])
@section('title', 'Documentos')
@section('content')
<div class="page-head">
    <div>
        <h1>Documentos enviados</h1>
        <p class="muted">A triagem lê só a 1ª página e pula projetos, memoriais, pareceres e avisos de sessão. A extração completa roda em segundo plano.
            @if ($inProgress)<strong>Há documentos em andamento: esta página se atualiza a cada 10 segundos.</strong>@endif</p>
    </div>
    <div class="actions"><a class="btn" href="{{ route('documents.create') }}">Enviar documentos</a></div>
</div>

@if ($documents->isEmpty())
    <div class="card">Nenhum documento enviado ainda.</div>
@else
    <div class="table-wrap">
        <table class="list">
            <thead><tr><th>Arquivo</th><th>Tipo</th><th>Situação</th><th>Contrato</th><th class="num">Custo (US$)</th><th></th></tr></thead>
            <tbody>
            @foreach ($documents as $document)
                @php
                    $cost = $document->spentUsd();
                    $mismatch = $document->type !== null && $document->detected_type !== null && $document->type !== $document->detected_type;
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('documents.file', $document) }}">{{ $document->original_name }}</a>
                        <div class="muted">enviado em {{ $document->created_at?->format('d/m/Y H:i') }}</div>
                    </td>
                    <td>
                        {{ $document->type?->label() ?? ($document->triage_category?->label() ?? 'A identificar') }}
                        @if ($document->type !== null)<div class="muted">{{ $document->type_source === 'usuario' ? 'informado no envio' : 'identificado pela IA' }}</div>@endif
                        @if ($mismatch)<div class="badge warn">a IA identificou: {{ $document->detected_type->label() }}</div>@endif
                    </td>
                    <td>
                        <span class="badge {{ $badge($document->extraction_status) }}">{{ $document->extraction_status->label() }}</span>
                        @if ($document->extraction_status === S::SkippedByTriage && $document->triage_reason)<div class="muted">{{ $document->triage_reason }}</div>@endif
                        @if ($document->extraction_error)<div class="error">{{ $document->extraction_error }}</div>@endif
                    </td>
                    <td>
                        @if ($document->contract)
                            <a href="{{ route('contracts.show', $document->contract) }}">{{ $document->contract->number ?? 'Rascunho #'.$document->contract->id }}</a>
                            <div class="muted">{{ $document->contract->status->label() }}</div>
                        @else — @endif
                    </td>
                    <td class="num">{{ $cost !== null ? str_replace('.', ',', $cost) : '—' }}</td>
                    <td>
                        @if (in_array($document->extraction_status, [S::SkippedByTriage, S::Failed], true))
                            <form method="POST" action="{{ route('documents.extract', $document) }}">@csrf
                                <button class="btn small secondary" type="submit">{{ $document->extraction_status === S::Failed ? 'Tentar de novo' : 'Extrair mesmo assim' }}</button>
                            </form>
                        @elseif ($document->contract && $document->contract->isDraft() && $document->extraction_status === S::Completed)
                            <a class="btn small" href="{{ route('contracts.review', $document->contract) }}">Conferir</a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @include('web.partials.pagination', ['paginator' => $documents])
@endif
@endsection
