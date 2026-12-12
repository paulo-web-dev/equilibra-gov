@extends('web.layout')
@section('title', 'Pleitos e prazos')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Acompanhamento</p>
        <h1>Pleitos e prazos</h1>
        <p class="muted">Pedidos de reequilíbrio (aumento de carga, LC 214/2025, art. 376) e manifestações sobre a redução de ofício (art. 375), com a situação e os prazos de cada contrato.</p>
    </div>
</div>

@if ($metrics['pressing'] !== [])
    <section class="card mb-6" aria-labelledby="urgentes-titulo">
        <h2 id="urgentes-titulo" class="card-title"><x-icon name="alarm-clock" class="h-5 w-5 text-rose-700" /> Prazos vencidos ou nos próximos 30 dias</h2>
        <ul class="m-0 grid list-none gap-2 p-0 md:grid-cols-2" data-testid="prazos-urgentes">
            @foreach ($metrics['pressing'] as $d)
                <a href="{{ route('claims.show', [$d['contract_id'], $d['kind_slug']]) }}" class="block no-underline">@include('web.claims._deadline', ['d' => [...$d, 'label' => 'Contrato '.$d['number'].' · '.$d['label']]])</a>
            @endforeach
        </ul>
    </section>
@endif

@if ($metrics['follow_up'] === [])
    <x-empty-state icon="scale" title="Nenhum contrato pede pleito agora">
        Quando a análise de um contrato indicar aumento de carga (direito a pedir) ou redução de ofício (risco), ele aparece aqui com o documento a gerar e os prazos.
    </x-empty-state>
@else
    @include('web.claims._table', ['rows' => $metrics['follow_up']])
@endif
@endsection
