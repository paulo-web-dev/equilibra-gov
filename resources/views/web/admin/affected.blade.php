{{-- Contracts whose latest analysis depends on this parameter, and the button to redo them. --}}
<h2 class="mb-3 mt-8">Análises afetadas</h2>
<div class="card" data-testid="analises-afetadas">
    @if ($affected->isEmpty())
        <p class="muted">Nenhum contrato conferido tem análise que dependa deste parâmetro.</p>
    @else
        <p class="mt-0">
            <strong>{{ $affected->count() }} {{ $affected->count() === 1 ? 'contrato conferido' : 'contratos conferidos' }}</strong>
            em {{ $affected->pluck('tenant_id')->unique()->count() }} {{ $affected->pluck('tenant_id')->unique()->count() === 1 ? 'órgão' : 'órgãos' }}
            {{ $affected->count() === 1 ? 'tem' : 'têm' }} a última análise ligada a este parâmetro.
            Refazer roda uma nova análise de cada um com os parâmetros atuais; as anteriores ficam no histórico do contrato.
        </p>
        <form method="POST" action="{{ $action }}">
            @csrf
            <button class="btn mt-3" type="submit"><x-icon name="refresh-cw" /> Refazer análises afetadas</button>
        </form>
    @endif
</div>
