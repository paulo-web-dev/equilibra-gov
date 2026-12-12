{{-- The data the engine reads changed after the latest analysis ($stale: ContractAnalyzer::staleness). --}}
@if (! empty($stale))
    <section class="mb-6 flex flex-col gap-3 rounded-2xl border-2 border-amber-300 bg-amber-50 p-4 shadow-card sm:flex-row sm:items-center sm:justify-between" role="status" data-testid="analise-desatualizada">
        <div class="flex gap-3">
            <x-icon name="triangle-alert" class="mt-0.5 h-6 w-6 shrink-0 text-amber-800" />
            <div>
                <p class="m-0 font-display text-base font-bold text-slate-900">A análise está desatualizada</p>
                <p class="m-0 text-sm text-slate-800">Estes dados mudaram depois da última análise, e o resultado abaixo ainda não os considera:</p>
                <ul class="m-0 mt-1 list-disc pl-5 text-sm text-slate-800">
                    @foreach ($stale as $change)<li><strong>{{ $change['label'] }}:</strong> {{ $change['from'] }} → {{ $change['to'] }}</li>@endforeach
                </ul>
            </div>
        </div>
        @can('analyze', $contract)
            <form method="POST" action="{{ route('contracts.analyze', $contract) }}" class="shrink-0">
                @csrf
                <button class="btn" type="submit" data-testid="refazer-analise-destaque"><x-icon name="refresh-cw" /> Refazer análise</button>
            </form>
        @else
            <p class="m-0 shrink-0 text-sm text-slate-700">Peça a um analista ou gestor para refazer a análise.</p>
        @endcan
    </section>
@endif
