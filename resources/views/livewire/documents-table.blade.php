@php
    use App\Enums\ExtractionStatus as S;
    $badge = fn (S $s) => match ($s) { S::Completed => 'ok', S::Failed => 'bad', S::SkippedByTriage, S::Skipped => '', default => 'info' };
    $icon = fn (S $s) => match ($s) { S::Completed => 'circle-check', S::Failed => 'triangle-alert', S::SkippedByTriage, S::Skipped => 'circle-minus', default => 'loader-circle' };
@endphp
<div @if ($inProgress) wire:poll.10s @endif>
    @if ($inProgress)
        <div class="alert" role="status"><x-icon name="loader-circle" class="h-5 w-5 animate-spin" /><div><strong>Há documentos em andamento.</strong> A lista se atualiza sozinha a cada 10 segundos.</div></div>
    @endif

    @if ($documents->isEmpty())
        <x-empty-state icon="inbox" title="Nenhum documento enviado ainda" action="Enviar documentos" :action-url="route('documents.create')">
            Envie o contrato e os documentos que o acompanham (aditivos, planilha de custos, BDI, proposta). A triagem decide o que vale ler por inteiro e a extração roda em segundo plano.
        </x-empty-state>
    @else
        <div class="table-wrap">
            <table class="list">
                <caption class="sr-only">Documentos enviados</caption>
                <thead><tr><th scope="col">Arquivo</th><th scope="col">Tipo</th><th scope="col">Situação</th><th scope="col">Contrato</th><th scope="col" class="num">Custo (US$)</th><th scope="col"><span class="sr-only">Ação</span></th></tr></thead>
                <tbody>
                @foreach ($documents as $document)
                    @php
                        $cost = $document->spentUsd();
                        $mismatch = $document->type !== null && $document->detected_type !== null && $document->type !== $document->detected_type;
                    @endphp
                    <tr wire:key="documento-{{ $document->id }}">
                        <td>
                            <a class="inline-flex items-center gap-1.5 font-medium" href="{{ route('documents.file', $document) }}"><x-icon name="file-text" class="h-4 w-4 shrink-0" />{{ $document->original_name }}</a>
                            <div class="text-xs text-slate-600">enviado em {{ $document->created_at?->format('d/m/Y H:i') }}</div>
                        </td>
                        <td>
                            {{ $document->type?->label() ?? ($document->triage_category?->label() ?? 'A identificar') }}
                            @if ($document->type !== null)<div class="text-xs text-slate-600">{{ $document->type_source === 'usuario' ? 'informado no envio' : 'identificado pela IA' }}</div>@endif
                            @if ($mismatch)<div class="badge warn mt-1">a IA identificou: {{ $document->detected_type->label() }}</div>@endif
                        </td>
                        <td class="max-w-xs">
                            <span class="badge {{ $badge($document->extraction_status) }}"><x-icon :name="$icon($document->extraction_status)" />{{ $document->extraction_status->label() }}</span>
                            @if ($document->extraction_status === S::SkippedByTriage && $document->triage_reason)<div class="mt-1 text-xs text-slate-600">{{ $document->triage_reason }}</div>@endif
                            @if ($document->extraction_error)<div class="error text-xs">{{ $document->extraction_error }}</div>@endif
                        </td>
                        <td>
                            @if ($document->contract)
                                <a href="{{ route('contracts.show', $document->contract) }}">{{ $document->contract->number ?? 'Rascunho #'.$document->contract->id }}</a>
                                <div class="text-xs text-slate-600">{{ $document->contract->status->label() }}</div>
                            @else — @endif
                        </td>
                        <td class="num">{{ $cost !== null ? str_replace('.', ',', $cost) : '—' }}</td>
                        <td class="text-right">
                            @if (in_array($document->extraction_status, [S::SkippedByTriage, S::Failed], true) && auth()->user()->can('extract', $document))
                                <form method="POST" action="{{ route('documents.extract', $document) }}">@csrf
                                    <button class="btn small secondary" type="submit"><x-icon name="refresh-cw" />{{ $document->extraction_status === S::Failed ? 'Tentar de novo' : 'Extrair mesmo assim' }}</button>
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
        {{ $documents->links() }}
    @endif
</div>
