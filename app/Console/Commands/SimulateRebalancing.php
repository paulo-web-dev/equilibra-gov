<?php

namespace App\Console\Commands;

use App\Domain\Rebalancing\Data\MunicipalIssRule;
use App\Domain\Rebalancing\Data\RebalancingInput;
use App\Domain\Rebalancing\Data\RebalancingResult;
use App\Domain\Rebalancing\Exceptions\InvalidSimulationInput;
use App\Domain\Rebalancing\Exceptions\MissingTaxParameters;
use App\Domain\Support\Format;
use App\Domain\Workweek\Data\WorkweekInput;
use App\Domain\Workweek\Exceptions\InvalidWorkweekInput;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use App\Services\ImpactSimulator;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Runs one rebalancing case in the terminal and prints the result, the alerts
 * and the calculation memory. Uses the parameters stored in the database.
 */
class SimulateRebalancing extends Command
{
    protected $signature = 'equilibra:simular
        {--valor= : Valor-base do contrato (saldo, global ou mensal), com ponto decimal. Ex.: 1000000.00}
        {--regime= : Regime da contratada: mei, simples_nacional, lucro_presumido ou lucro_real}
        {--materiais=0 : % dos custos diretos em materiais/insumos que geram crédito}
        {--iss=0 : Alíquota do ISS (%)}
        {--base-iss=100 : % do preço que compõe a base do ISS}
        {--ano=2027 : Ano de referência (2027 a 2033)}
        {--cenario=ambos : senado (principal), tcu (alternativo) ou ambos}
        {--data-proposta= : Data da proposta (AAAA-MM-DD)}
        {--regime-regular : Simples Nacional optante pelo regime regular (híbrido) de IBS/CBS}
        {--estoques : Fornecimento a partir de estoques anteriores à reforma}
        {--matriz-risco-contratada : Matriz de risco atribui o risco tributário à contratada}
        {--receita-cumulativa : Lucro real com receita no regime cumulativo (art. 10 da Lei 10.833/2003)}
        {--margem= : Margem de neutralidade em pontos percentuais (padrão: config)}
        {--k= : K = 1 + custos indiretos + lucro (padrão: 1.15, Acórdão 3.290/2026)}
        {--icms-materiais= : ICMS embutido nos materiais em 2026, % (padrão: 18)}
        {--municipio= : Código IBGE do município (7 dígitos), para a regra da base do ISS}
        {--iss-sem-ibs-cbs : ISS sem IBS/CBS na base (sobrepõe a regra do município)}
        {--mao-de-obra= : Parcela do preço em mão de obra, na mesma base do valor; ativa a simulação 6x1}
        {--jornada-cct=44 : Jornada semanal da convenção coletiva (h)}
        {--divisor-cct=220 : Divisor mensal da convenção coletiva (h)}';

    protected $description = 'Simula o reequilíbrio tributário (LC 214/2025) e o impacto da jornada (EC 141/2026) de um contrato';

    private const SCENARIOS = [
        'senado' => [TaxScenario::Primary],
        'principal' => [TaxScenario::Primary],
        'tcu' => [TaxScenario::Alternative],
        'alternativo' => [TaxScenario::Alternative],
        'ambos' => [TaxScenario::Primary, TaxScenario::Alternative],
    ];

    public function handle(ImpactSimulator $simulator): int
    {
        try {
            $scenarios = $this->scenarios();
            $issRule = $simulator->issRuleFor($this->option('municipio'));

            if ($this->option('iss-sem-ibs-cbs')) {
                $issRule = new MunicipalIssRule(includesIbsCbs: false, confirmed: false, source: 'informado em --iss-sem-ibs-cbs');
            }

            foreach ($scenarios as $scenario) {
                $result = $simulator->simulate($this->input($scenario, $issRule), $this->labor());
                $this->render($result);
            }
        } catch (InvalidSimulationInput|InvalidWorkweekInput|MissingTaxParameters|InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return list<TaxScenario> */
    private function scenarios(): array
    {
        $option = mb_strtolower((string) $this->option('cenario'));

        return self::SCENARIOS[$option]
            ?? throw new InvalidArgumentException('Valor inválido para o cenário: use senado, tcu, principal, alternativo ou ambos.');
    }

    private function input(TaxScenario $scenario, MunicipalIssRule $issRule): RebalancingInput
    {
        $regime = $this->option('regime');
        $taxRegime = $regime === null ? null : (TaxRegime::tryFrom((string) $regime)
            ?? throw new InvalidArgumentException('Regime inválido em --regime: use mei, simples_nacional, lucro_presumido ou lucro_real.'));

        $year = filter_var($this->option('ano'), FILTER_VALIDATE_INT);

        if ($year === false) {
            throw new InvalidArgumentException('O ano de referência (--ano) deve ser um número inteiro.');
        }

        return new RebalancingInput(
            contractValue: (string) $this->option('valor'),
            taxRegime: $taxRegime,
            materialsShare: (string) $this->option('materiais'),
            issRate: (string) $this->option('iss'),
            referenceYear: $year,
            scenario: $scenario,
            proposalDate: $this->option('data-proposta'),
            issBaseShare: (string) $this->option('base-iss'),
            optsRegularIbsCbs: (bool) $this->option('regime-regular'),
            hasInventory: (bool) $this->option('estoques'),
            taxRiskAssignedToContractor: (bool) $this->option('matriz-risco-contratada'),
            realProfitCumulativeRevenue: (bool) $this->option('receita-cumulativa'),
            neutralMargin: $this->option('margem'),
            markup: $this->option('k'),
            materialsIcmsRate: $this->option('icms-materiais'),
            issIncludesIbsCbs: $issRule->includesIbsCbs,
            issBaseRuleConfirmed: $issRule->confirmed,
            issBaseRuleSource: $issRule->source,
        );
    }

    private function labor(): ?WorkweekInput
    {
        if ($this->option('mao-de-obra') === null) {
            return null;
        }

        return new WorkweekInput(
            laborCost: (string) $this->option('mao-de-obra'),
            cctWeeklyHours: (string) $this->option('jornada-cct'),
            cctMonthlyDivisor: (string) $this->option('divisor-cct'),
            referenceDate: sprintf('%d-01-01', (int) $this->option('ano')),
        );
    }

    private function render(RebalancingResult $r): void
    {
        $this->newLine();
        $this->info(sprintf('══ %s — %d ══', $r->scenario->label(), $r->referenceYear));
        $this->line(sprintf('Parâmetros: %s [%s]', $r->taxParameterDescription, $r->normativeStatus->label()));

        if (! $r->calculable) {
            $this->warn('Não calculado: a lógica padrão não se aplica a este caso.');
        } else {
            $rows = [
                ['Valor-base', Format::money($r->contractValue)],
                ['Regime de PIS/Cofins (antes)', $r->pisCofinsRegime->label()],
                ['Premissas do preço', sprintf('K = %s; ICMS nos materiais %s; %s', Format::decimal($r->markup, 4), Format::percent($r->materialsIcmsRate), $r->issIncludesIbsCbs ? 'ISS com IBS/CBS na base' : 'ISS sem IBS/CBS na base')],
                ['Alíquota IBS/CBS nas compras governamentais', Format::percent($r->effectiveGovernmentRate)],
                ['Carga efetiva antes (2026)', sprintf('%s (%s)', Format::money($r->burdenBefore), Format::percent($r->burdenBeforeRate))],
                ['Carga efetiva depois', sprintf('%s (%s)', Format::money($r->burdenAfter), Format::percent($r->burdenAfterRate))],
                ['Novo valor (tributário)', Format::money($r->taxAdjustedValue)],
                ['Variação tributária', sprintf('%s (%s)', Format::signedPercent($r->taxVariationPercent), Format::money($r->taxVariationAmount))],
            ];

            if ($r->workweek !== null) {
                $rows[] = ['Jornada (EC 141/2026)', sprintf(
                    '%sh → %sh: %s de horas; custo %s',
                    Format::decimal($r->workweek->previousWeeklyHours, 2),
                    Format::decimal($r->workweek->newWeeklyHours, 2),
                    Format::signedPercent($r->workweek->hoursVariationPercent),
                    Format::money($r->workweek->costIncrease),
                )];
                $rows[] = ['Jornada no regime atual', Format::signedPercent($r->laborCurrentRegimePercent)];
                $rows[] = ['Variação da jornada (regime novo)', sprintf('%s (%s)', Format::signedPercent($r->laborVariationPercent), Format::money($r->laborVariationAmount))];
                $rows[] = ['Novo valor (combinado)', Format::money($r->newValue)];
                $rows[] = ['Variação combinada', sprintf('%s (%s)', Format::signedPercent($r->variationPercent), Format::money($r->variationAmount))];
            }

            $rows[] = ['Ponto de virada (materiais/custos diretos)', $r->materialsBreakEven === null ? '—' : Format::percent($r->materialsBreakEven)];
            $rows[] = ['Sentido', $r->direction->label()];
            $rows[] = ['Aplicável (arts. 373 a 377)', $r->applicable ? 'Sim' : 'Não — valores de referência'];

            $this->table(['Item', 'Resultado'], $rows);
        }

        $alerts = [...$r->alerts, ...($r->workweek?->alerts ?? [])];

        if ($alerts !== []) {
            $this->line('Alertas:');

            foreach ($alerts as $alert) {
                $this->line(sprintf('  [%s] %s', $alert->level->label(), $alert->message));
            }
        }

        $this->newLine();
        $this->line('Memória de cálculo:');

        foreach ([...$r->memory, ...($r->workweek?->memory ?? [])] as $line) {
            $this->line('  '.$line);
        }

        if ($r->assumptions !== []) {
            $this->newLine();
            $this->line('Premissas:');

            foreach ($r->assumptions as $assumption) {
                $this->line('  - '.$assumption);
            }
        }
    }
}
