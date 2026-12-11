<?php

namespace App\Services\Reports;

use App\Enums\ContractStatus;
use App\Enums\ReportCategory;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use Illuminate\Support\Carbon;

/**
 * Numbers of the dashboard, read from the portfolio (latest analysis of each
 * contract) and the tenant's own records. Nothing is recalculated here and no
 * rule is new: it only counts and sums what the analyses already say.
 */
final class DashboardMetrics
{
    public const TOP = 10;

    public const MONTHS = 12;

    /**
     * @param  array<string, mixed>  $portfolio  output of PortfolioReportBuilder::build()
     * @return array<string, mixed>
     */
    public function build(Tenant $tenant, array $portfolio, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $groups = collect($portfolio['groups'])->keyBy('category');
        $rows = collect($portfolio['groups'])->flatMap(fn (array $g) => $g['contracts']);
        $reviewed = $rows->where('status', ContractStatus::Reviewed->value);
        $drafts = $rows->where('status', ContractStatus::Draft->value);
        $analyzedIds = Analysis::query()->distinct()->pluck('contract_id')->all();

        return [
            'kpis' => $this->kpis($rows, $groups, $drafts->count(), count(array_intersect($reviewed->pluck('contract_id')->all(), $analyzedIds))),
            'charts' => [
                'verdicts' => $groups->map(fn (array $g) => ['category' => $g['category'], 'label' => $g['label'], 'count' => $g['count']])->values()->all(),
                'top_impact' => $this->topImpact($rows),
                'monthly' => $this->monthly($today),
                'regimes' => $reviewed->countBy('tax_regime_label')->sortDesc()->map(fn (int $n, string $label) => ['label' => $label, 'count' => $n])->values()->all(),
            ],
            'attention' => [
                'drafts' => Contract::query()->where('status', ContractStatus::Draft)->withCount('documents')->orderByDesc('id')->limit(5)->get()
                    ->map(fn (Contract $c) => ['contract_id' => $c->id, 'number' => $c->number, 'documents' => $c->documents_count])->all(),
                'drafts_total' => $drafts->count(),
                'missing' => $reviewed->where('category', ReportCategory::MissingData->value)->take(5)
                    ->map(fn (array $r) => ['contract_id' => $r['contract_id'], 'number' => $r['number'], 'summary' => trim(($r['summary']['who'] ?? '').' '.($r['summary']['deadline'] ?? ''))])->values()->all(),
                'missing_total' => $reviewed->where('category', ReportCategory::MissingData->value)->count(),
                'deadlines' => $this->deadlines($rows, $today),
            ],
            'progress' => $this->progress($tenant, $rows, $drafts->count()),
        ];
    }

    /** @return array<string, mixed> */
    private function kpis($rows, $groups, int $drafts, int $analyzed): array
    {
        $cost = (string) config('equilibra.report.instruction_cost');
        $reductions = $rows->where('category', ReportCategory::Reduce->value)->whereNotNull('impact_amount');
        // Potential saving: each reduction net of the cost of instructing its process
        // (Acórdão 3.290/2026); a reduction smaller than the cost adds nothing.
        $savings = $reductions->reduce(function (string $sum, array $r) use ($cost) {
            $net = bcsub(ltrim($r['impact_amount'], '-'), $cost, 2);

            return bccomp($net, '0', 2) > 0 ? bcadd($sum, $net, 2) : $sum;
        }, '0.00');

        return [
            'registered' => $rows->count(),
            'analyzed' => $analyzed,
            'awaiting_review' => $drafts,
            'reduction_amount' => $groups[ReportCategory::Reduce->value]['total_impact_amount'] ?? '0.00',
            'reduction_count' => $groups[ReportCategory::Reduce->value]['count'] ?? 0,
            'increase_amount' => $groups[ReportCategory::AwaitRequest->value]['total_impact_amount'] ?? '0.00',
            'increase_count' => $groups[ReportCategory::AwaitRequest->value]['count'] ?? 0,
            'savings_amount' => $savings,
            'instruction_cost' => $cost,
            'savings_processes' => $reductions->count(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function topImpact($rows): array
    {
        return $rows->whereNotNull('impact_amount')
            ->sortByDesc(fn (array $r) => (float) ltrim($r['impact_amount'], '-'))
            ->take(self::TOP)
            ->map(fn (array $r) => [
                'contract_id' => $r['contract_id'],
                'label' => $r['number'] ?? 'Contrato #'.$r['contract_id'],
                'amount' => $r['impact_amount'],
                'category' => $r['category'],
            ])->values()->all();
    }

    /**
     * Contracts analyzed per month (distinct contracts with a run in the month),
     * for the last 12 months. Grouped in PHP: no driver-specific date SQL.
     *
     * @return list<array{month: string, label: string, count: int}>
     */
    private function monthly(Carbon $today): array
    {
        $start = $today->copy()->startOfMonth()->subMonths(self::MONTHS - 1);
        $seen = [];

        foreach (Analysis::query()->where('created_at', '>=', $start)->get(['contract_id', 'created_at']) as $analysis) {
            $seen[$analysis->created_at->format('Y-m')][$analysis->contract_id] = true;
        }

        $months = [];
        $names = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $start->copy()->addMonths($i);
            $months[] = [
                'month' => $month->format('Y-m'),
                'label' => $names[$month->month - 1].'/'.$month->format('y'),
                'count' => count($seen[$month->format('Y-m')] ?? []),
            ];
        }

        return $months;
    }

    /**
     * The two dates that matter for the portfolio as a whole, with a countdown.
     * 31/12/2026 is a recommendation of the report (not a legal deadline);
     * 16/10/2027 is the legal deadline of the workweek amendment.
     *
     * @return list<array<string, mixed>>
     */
    private function deadlines($rows, Carbon $today): array
    {
        $eve = Carbon::parse((string) config('equilibra.report.reform_start'))->subDay();
        $amendment = Carbon::parse((string) config('equilibra.report.labor_amendment_deadline'));
        $toAct = $rows->whereIn('category', [ReportCategory::Reduce->value, ReportCategory::AwaitRequest->value, ReportCategory::MissingData->value])->count();
        $withLabor = $rows->whereNotNull('labor_increase_percent')->count();
        $items = [];

        if ($toAct > 0) {
            $items[] = [
                'key' => 'instrucao',
                'date' => $eve->toDateString(),
                'title' => 'Requisitar documentos e instruir os processos',
                'detail' => $toAct.' '.($toAct === 1 ? 'contrato pede' : 'contratos pedem').' providência antes dos efeitos da reforma em '.Carbon::parse((string) config('equilibra.report.reform_start'))->format('d/m/Y').'.',
                'nature' => 'recomendado',
                'nature_label' => 'Recomendado (não é prazo legal)',
                'days' => (int) $today->diffInDays($eve, false),
            ];
        }

        if ($withLabor > 0) {
            $items[] = [
                'key' => 'aditivo_jornada',
                'date' => $amendment->toDateString(),
                'title' => 'Termo aditivo da jornada (fim da escala 6x1)',
                'detail' => $withLabor.' '.($withLabor === 1 ? 'contrato com' : 'contratos com').' repactuação pela jornada; prazo de '.config('equilibra.report.labor_amendment_source').'.',
                'nature' => 'legal',
                'nature_label' => 'Prazo legal',
                'days' => (int) $today->diffInDays($amendment, false),
            ];
        }

        return $items;
    }

    /** @return array{steps: list<array<string, mixed>>, done: int, total: int} */
    private function progress(Tenant $tenant, $rows, int $drafts): array
    {
        $hasContracts = $rows->isNotEmpty();
        $steps = [
            ['key' => 'enviar', 'title' => 'Enviar os documentos de um contrato', 'hint' => 'Contrato, aditivos, planilha de custos e BDI, num envio só.', 'route' => 'documents.create',
                'done' => ContractDocument::query()->exists() || $hasContracts],
            ['key' => 'conferir', 'title' => 'Conferir os campos extraídos', 'hint' => 'Cada campo vem com o trecho e a página do documento.', 'route' => 'contracts.index',
                'done' => $rows->contains('status', ContractStatus::Reviewed->value)],
            ['key' => 'analisar', 'title' => 'Analisar o contrato', 'hint' => '"Marcar como conferido e analisar" roda o motor de cálculo.', 'route' => 'contracts.index',
                'done' => Analysis::query()->exists()],
            ['key' => 'relatorio', 'title' => 'Abrir o relatório de um contrato', 'hint' => 'Recomendação, rito, prazos e memória de cálculo.', 'route' => 'contracts.index',
                'done' => $tenant->first_report_viewed_at !== null],
            ['key' => 'carteira', 'title' => 'Deixar a carteira em dia', 'hint' => 'Nenhum rascunho parado e nenhum contrato com dados faltando.', 'route' => 'contracts.index',
                'done' => $hasContracts && $drafts === 0 && ! $rows->contains('category', ReportCategory::MissingData->value)],
        ];

        return ['steps' => $steps, 'done' => count(array_filter($steps, fn (array $s) => $s['done'])), 'total' => count($steps)];
    }
}
