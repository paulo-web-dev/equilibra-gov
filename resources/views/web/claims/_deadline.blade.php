{{-- One deadline of a filing ($d: Deadline::toArray()), with the countdown. --}}
@php
    $days = $d['days_left'];
    $countdown = match (true) {
        $days === null => 'sem data fixada',
        $days > 1 => 'faltam '.$days.' dias',
        $days === 1 => 'falta 1 dia',
        $days === 0 => 'vence hoje',
        default => 'venceu há '.abs($days).' '.(abs($days) === 1 ? 'dia' : 'dias'),
    };
    $natures = ['legal' => 'prazo legal', 'orgao' => 'prazo do órgão', 'contrato' => 'do contrato', 'estimado' => config('equilibra.claims.estimate_label'), 'sem_data' => 'sem data'];
@endphp
<li class="deadline-{{ $d['level'] }} flex items-start gap-3 rounded-xl border px-3 py-2" data-deadline="{{ $d['key'] }}" data-level="{{ $d['level'] }}">
    <x-icon name="{{ in_array($d['level'], ['vencido', 'urgente'], true) ? 'alarm-clock' : 'calendar-clock' }}" class="mt-0.5 h-5 w-5 shrink-0 text-slate-700" />
    <div class="min-w-0">
        <p class="m-0 text-sm font-semibold text-slate-900">{{ $d['label'] }}</p>
        <p class="m-0 text-xs text-slate-700">
            @if ($d['due'])<strong>{{ \App\Support\ReportFormat::date($d['due']) }}</strong> · {{ $countdown }} · @endif{{ $natures[$d['nature']] ?? $d['nature'] }}
        </p>
        <p class="m-0 text-xs text-slate-600">{{ $d['rule'] }}</p>
    </div>
</li>
