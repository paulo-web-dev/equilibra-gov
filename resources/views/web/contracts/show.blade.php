@php
    use App\Support\ReportFormat as F;
    $badge = ['reduzir_de_oficio' => 'ok', 'aguardar_pedido' => 'warn', 'sem_efeito' => '', 'faltam_dados' => 'bad'];
@endphp
@extends('web.layout')
@section('title', 'Contrato '.($contract->number ?? $contract->id))
@section('content')
<div class="page-head">
    <div>
        <p class="muted"><a href="{{ route('contracts.index') }}">Contratos</a> ›</p>
        <h1>Contrato {{ $contract->number ?? '#'.$contract->id }}</h1>
        <p class="muted">{{ $contract->object }}</p>
    </div>
    <div class="actions">
        @if ($report)
            <a class="btn" href="{{ route('contracts.report', ['contract' => $contract, 'format' => 'pdf']) }}">Baixar relatório (PDF)</a>
        @endif
        <form method="POST" action="{{ route('contracts.analyze', $contract) }}">@csrf<button class="btn secondary" type="submit">Refazer análise</button></form>
    </div>
</div>

@if (! $report)
    <div class="card">
        <p><strong>Este contrato ainda não tem análise.</strong> Use "Refazer análise" para rodar o motor com os parâmetros vigentes.</p>
    </div>
@else
    @php $rec = $report['recommendation']; @endphp
    <div class="card">
        <div class="inline" style="margin-bottom: 8px;">
            <span class="badge {{ $badge[$rec['category']] ?? '' }}">{{ $rec['category_label'] }}</span>
            @if ($rec['priority'])<span @class(['badge', 'bad' => $rec['priority'] === 'prioritario'])>{{ $rec['priority_label'] }}</span>@endif
            <span class="muted">Análise de {{ F::dateTime($report['meta']['analysis']['created_at'] ?? null) }}</span>
        </div>
        <dl class="kv">
            <dt>Quem age</dt><dd>{{ $report['summary']['who'] }}</dd>
            <dt>Impacto</dt><dd>{{ $report['summary']['impact'] }}</dd>
            <dt>Prazo</dt><dd>{{ $report['summary']['deadline'] }}</dd>
            <dt>Base</dt><dd>{{ F::money($report['base']['base_value'] ?? $report['base']['amount']) }} — {{ $report['base']['calculation'] }}</dd>
        </dl>
        @if ($report['base']['alert'])<div class="alert atencao">{{ $report['base']['alert'] }}</div>@endif
    </div>

    <div class="two">
        <div class="card">
            <h3 style="margin-top: 0;">Próximos passos</h3>
            <ul class="checklist">
                @foreach ($rec['next_steps'] as $step)
                    <li>
                        <span class="when">{{ \Illuminate\Support\Str::ucfirst($step['when']) }}<span class="nature">{{ $step['nature_label'] }}</span></span>
                        <span>{{ $step['action'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="card">
            <h3 style="margin-top: 0;">Contratada e documentos</h3>
            <dl class="kv">
                <dt>Contratada</dt><dd>{{ $report['header']['supplier']['name'] ?? '—' }}</dd>
                <dt>CNPJ</dt><dd>{{ $report['header']['supplier']['cnpj'] ?? '—' }}</dd>
                <dt>Regime</dt><dd>{{ $report['header']['supplier']['tax_regime_label'] ?? 'Não informado' }}</dd>
                <dt>Receita</dt><dd>{{ $report['header']['registry']['description'] }}</dd>
                <dt>Vigência</dt><dd>{{ F::date($report['header']['contract']['starts_on']) }} a {{ F::date($report['header']['contract']['ends_on']) }}</dd>
            </dl>
            @if ($contract->documents->isNotEmpty())
                <h3>Documentos</h3>
                <ul>
                    @foreach ($contract->documents as $document)
                        <li><a href="{{ route('documents.file', $document) }}">{{ $document->original_name }}</a> <span class="muted">{{ $document->type?->label() ?? 'tipo não identificado' }}</span></li>
                    @endforeach
                </ul>
            @else
                <p class="muted">Contrato cadastrado sem documentos.</p>
            @endif
        </div>
    </div>

    <h2>Relatório completo</h2>
    <p class="muted">Mesmo conteúdo do PDF: recomendação e rito, impacto nos cenários Senado e TCU, 6x1, dados conferidos e memória de cálculo.</p>
    <iframe class="report-frame" title="Relatório do contrato" src="{{ route('contracts.report', $contract) }}"></iframe>
@endif
@endsection
