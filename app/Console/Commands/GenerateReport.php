<?php

namespace App\Console\Commands;

use App\Enums\ContractStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Contract;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Reports\ContractReportBuilder;
use App\Support\PdfRenderer;
use App\Support\ReportFormat as F;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;

/**
 * Report of one contract in the terminal (summary, recommendation, rite),
 * as JSON or as PDF. Platform task: finds the contract in any tenant and
 * runs as that tenant.
 */
class GenerateReport extends Command
{
    protected $signature = 'equilibra:relatorio
        {contrato : ID do contrato}
        {--pdf= : Grava o relatório em PDF neste arquivo}
        {--json : Imprime o relatório em JSON}
        {--analisar : Roda uma nova análise antes (contrato conferido)}';

    protected $description = 'Gera o relatório ponto a ponto de um contrato a partir da última análise (terminal, JSON ou PDF)';

    public function handle(TenantContext $context, ContractReportBuilder $builder, ContractAnalyzer $analyzer, PdfRenderer $pdf): int
    {
        $contract = Contract::withoutGlobalScope(TenantScope::class)->find($this->argument('contrato'));

        if ($contract === null) {
            $this->error('Contrato não encontrado.');

            return self::FAILURE;
        }

        return $context->runAs($contract->tenant_id, function () use ($contract, $builder, $analyzer, $pdf) {
            $contract = Contract::with('supplier')->findOrFail($contract->id);

            if ($this->option('analisar')) {
                if ($contract->status !== ContractStatus::Reviewed) {
                    $this->error('A análise só roda em contratos conferidos.');

                    return self::FAILURE;
                }

                $analyzer->run($contract);
            }

            try {
                $report = $builder->build($contract);
            } catch (BusinessRuleViolation $e) {
                $this->error($e->getMessage().' Use --analisar.');

                return self::FAILURE;
            }

            if ($this->option('json')) {
                $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            } else {
                $this->printSummary($report);
            }

            if (($path = $this->option('pdf')) !== null) {
                file_put_contents($path, $pdf->render(view('reports.contract', ['report' => $report])->render()));
                $this->info("PDF gravado em {$path}");
            }

            return self::SUCCESS;
        });
    }

    /** @param array<string, mixed> $report */
    private function printSummary(array $report): void
    {
        $h = $report['header'];
        $rec = $report['recommendation'];

        $this->line(sprintf('<options=bold>Contrato %s</> — %s', $h['contract']['number'], $h['contract']['object']));
        $this->line(sprintf('Órgão: %s · Contratada: %s (%s) · %s', $h['public_body']['name'], $h['supplier']['name'], $h['supplier']['cnpj'], $h['supplier']['tax_regime_label']));
        $this->line('Receita: '.$h['registry']['description']);
        $this->newLine();
        $this->line(sprintf('<options=bold>%s</>%s', mb_strtoupper($rec['category_label']), $rec['priority_label'] ? ' · '.$rec['priority_label'] : ''));
        $this->line('Quem age: '.$report['summary']['who']);
        $this->line('Impacto:  '.$report['summary']['impact']);
        $this->line('Prazo:    '.$report['summary']['deadline']);
        $this->line(sprintf('Base:     %s — %s', F::money($report['base']['amount']), $report['base']['calculation']));

        if ($report['base']['alert']) {
            $this->warn('          '.$report['base']['alert']);
        }

        $this->newLine();
        $this->line('<options=bold>Recomendação e rito</>: '.$rec['actor_label']);
        array_map(fn ($r) => $this->line('  · '.$r), [...$rec['rationale'], ...$rec['notes']]);

        if ($rec['priority_reason']) {
            $this->line('  · '.$rec['priority_reason']);
        }

        foreach ($rec['steps'] as $i => $step) {
            $this->line(sprintf('  %d. %s', $i + 1, $step));
        }

        if ($rec['documents'] !== []) {
            $this->line('<options=bold>Documentos a pedir</>:');
            array_map(fn ($d) => $this->line('  - '.$d), $rec['documents']);
        }

        $this->newLine();
        $this->line('<options=bold>Próximos passos</>:');
        array_map(fn ($step) => $this->line(sprintf('  [ ] %s — %s', mb_strtoupper(mb_substr($step['when'], 0, 1)).mb_substr($step['when'], 1), $step['action'])), $rec['next_steps']);
        $this->line('  <fg=gray>"Recomendado" = data sugerida pelo relatório, não é prazo legal.</>');

        foreach ($report['tax_reform']['years'] as $year) {
            $this->newLine();
            $this->table(
                ['Ano '.$year['year'], ...array_map(fn ($s) => $s === null ? '—' : $s['source_label'], array_values($year['scenarios']))],
                [
                    ['Carga antes', ...$this->cells($year, fn ($s) => F::money($s['burden_before']['amount'] ?? null))],
                    ['Carga depois', ...$this->cells($year, fn ($s) => F::money($s['burden_after']['amount'] ?? null))],
                    ['Variação tributária', ...$this->cells($year, fn ($s) => F::percent($s['tax_variation']['percent'] ?? null, 4, true).' ('.F::money($s['tax_variation']['amount'] ?? null, true).')')],
                    ['Sentido', ...$this->cells($year, fn ($s) => $s['direction']['label'] ?? 'Não calculado')],
                ],
            );
        }

        if ($report['workweek']['not_applicable'] ?? null) {
            $this->line('6x1 — '.$report['workweek']['not_applicable']);
        } elseif ($report['workweek'] !== null) {
            foreach ($report['workweek']['alerts'] ?? [] as $alert) {
                $this->warn('6x1 — '.$alert['message']);
            }

            foreach ($report['workweek']['stages'] as $stage) {
                $this->line($stage['applies']
                    ? sprintf('6x1 — %s, a partir de %s: saldo %s, horas %s, acréscimo %s (%s do preço)', $stage['legal_source'], F::date($stage['from']), F::money($stage['balance']['amount']), F::percent($stage['hours_variation_percent'], 4, true), F::money($stage['cost_increase'], true), F::percent($stage['price_share_increase_percent'], 2, true))
                    : sprintf('6x1 — %s, a partir de %s: não se aplica (%s)', $stage['legal_source'], F::date($stage['from']), $stage['reason']));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $year
     * @return list<string>
     */
    private function cells(array $year, callable $value): array
    {
        return array_map(fn ($s) => $s === null ? '—' : (string) $value($s), array_values($year['scenarios']));
    }
}
