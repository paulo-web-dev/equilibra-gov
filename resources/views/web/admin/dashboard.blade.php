@php use App\Support\ReportFormat as F; @endphp
@extends('web.layout')
@section('title', 'Painel ADM')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Módulo ADM · plataforma</p>
        <h1>Painel da plataforma</h1>
        <p class="muted">Clientes por situação da assinatura, assinaturas que vencem nos próximos {{ $expiringDays }} dias e uso de IA por cliente.</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('admin.tenants.index') }}"><x-icon name="building-2" /> Clientes</a>
        <a class="btn" href="{{ route('admin.tenants.create') }}"><x-icon name="user-plus" /> Novo cliente</a>
    </div>
</div>

<section aria-label="Clientes por situação" class="grid grid-cols-2 gap-4 lg:grid-cols-5">
    <div class="card-tight" data-testid="adm-total"><p class="eyebrow m-0">Clientes</p><p class="m-0 mt-2 font-display text-3xl font-bold text-slate-900">{{ $total }}</p><p class="muted m-0">cadastrados</p></div>
    @foreach (\App\Enums\SubscriptionStatus::cases() as $status)
        <a class="card-tight no-underline hover:no-underline" href="{{ route('admin.tenants.index', ['situacao' => $status->value]) }}" data-testid="adm-situacao-{{ $status->value }}">
            <p class="eyebrow m-0">{{ $status->label() }}</p>
            <p class="m-0 mt-2 font-display text-3xl font-bold text-slate-900">{{ $byStatus[$status->value] }}</p>
            <p class="muted m-0">{{ $status->isReadOnly() ? 'somente leitura' : 'acesso completo' }}</p>
        </a>
    @endforeach
</section>

<div class="mt-8 grid gap-6 xl:grid-cols-2">
    <section aria-labelledby="vencendo">
        <h2 id="vencendo" class="mb-3 mt-0 flex items-center gap-2"><x-icon name="calendar-clock" /> Vencendo em {{ $expiringDays }} dias</h2>
        @if ($expiring->isEmpty())
            <p class="muted">Nenhuma assinatura vence nos próximos {{ $expiringDays }} dias.</p>
        @else
            <div class="table-wrap">
                <table class="list" data-testid="adm-vencendo">
                    <thead><tr><th>Cliente</th><th>Plano</th><th>Fim</th><th class="num">Faltam</th></tr></thead>
                    <tbody>
                    @foreach ($expiring as $t)
                        @php $days = (int) now()->startOfDay()->diffInDays($t->subscription_ends_on, false); @endphp
                        <tr>
                            <td><a href="{{ route('admin.tenants.show', $t) }}">{{ $t->legal_name }}</a><div class="muted">{{ $t->subscriptionStatus()->label() }}</div></td>
                            <td>{{ $t->plan?->label() ?? '—' }}</td>
                            <td>{{ $t->subscription_ends_on->format('d/m/Y') }}</td>
                            <td class="num">{{ $days === 0 ? 'hoje' : $days.' dia(s)' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section aria-labelledby="uso-ia">
        <h2 id="uso-ia" class="mb-3 mt-0 flex items-center gap-2"><x-icon name="bot" /> Uso de IA por cliente</h2>
        <p class="muted">Custo estimado (extração + triagem) dos documentos recebidos: {{ $monthLabel }} {{ F::usd($aiMonthTotal) }} · {{ $previousLabel }} {{ F::usd($aiPreviousTotal) }}.</p>
        @if ($ai->isEmpty())
            <p class="muted">Nenhum uso de IA neste mês nem no anterior.</p>
        @else
            <div class="table-wrap">
                <table class="list" data-testid="adm-uso-ia">
                    <thead><tr><th>Cliente</th><th class="num">{{ $monthLabel }}</th><th class="num">{{ $previousLabel }}</th></tr></thead>
                    <tbody>
                    @foreach ($ai as $row)
                        <tr>
                            <td><a href="{{ route('admin.tenants.show', $row['tenant']) }}">{{ $row['tenant']->legal_name }}</a></td>
                            <td class="num">{{ F::usd($row['month']) }}</td>
                            <td class="num">{{ F::usd($row['previous']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
