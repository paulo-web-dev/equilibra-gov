<?php

namespace App\Domain\Rebalancing;

use App\Domain\Rebalancing\Data\LegacyTaxRates;
use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Domain\Rebalancing\Data\RebalancingInput;
use App\Domain\Rebalancing\Data\RebalancingResult;
use App\Domain\Rebalancing\Data\RebalancingRules;
use App\Domain\Rebalancing\Data\TaxRates;
use App\Domain\Rebalancing\Exceptions\InvalidSimulationInput;
use App\Domain\Support\Decimal;
use App\Domain\Support\Format;
use App\Domain\Workweek\Data\WorkweekResult;
use App\Enums\AlertLevel;
use App\Enums\PisCofinsRegime;
use App\Enums\RebalancingDirection;
use App\Enums\TaxRegime;

/**
 * Tax rebalancing of a public contract (LC 214/2025, arts. 373 a 377) by the
 * EFFECTIVE tax burden borne by the contractor — never a rate swap.
 *
 * Per unit of the current value V (2026 = "antes"):
 *
 *   PIS/Cofins₀ = V·k − (não cumulativo ? V·m·k : 0)
 *   ISS₀        = V·b·s
 *   R₀          = V − PIS/Cofins₀ − ISS₀          (receita líquida de tributos)
 *
 * In the reference year ("depois"), IBS/CBS is charged on top of the base B
 * at the government-purchase rate tₑ = t·(1 − redutor), and the contractor
 * credits the IBS/CBS embedded in its materials (price kept):
 *
 *   C   = V·m·t ÷ (1 + t)
 *   B   = (R₀ + ΔL − C) ÷ (1 − s·f·b)            (preserves R₀; ΔL = 6x1 labor increase)
 *   V₁  = B·(1 + tₑ)                             (full pass-through, art. 374, §1º)
 *
 * k = PIS+Cofins of the regime, m = materials share, s = ISS rate, b = ISS
 * base share, f = ISS phase-out factor of the year, t = CBS+IBS.
 *
 * Pure: inputs and parameters arrive as DTOs; no HTTP, no Eloquent.
 */
final class RebalancingCalculator
{
    public function __construct(
        private readonly LegacyTaxRates $legacy,
        private readonly RebalancingRules $rules,
    ) {}

    public function calculate(RebalancingInput $input, TaxRates $rates, ?WorkweekResult $workweek = null): RebalancingResult
    {
        $this->assertCompatible($input, $rates, $workweek);

        $margin = Decimal::round($input->neutralMargin ?? $this->rules->neutralMargin, 4);
        [$applicable, $alerts] = $this->contextAlerts($input, $rates);
        $blocking = $this->blockingAlerts($input);

        if ($blocking !== []) {
            return $this->notCalculable($input, $rates, $margin, $applicable, [...$blocking, ...$alerts], $workweek);
        }

        $regime = $this->pisCofinsRegime($input);

        if ($input->realProfitCumulativeRevenue) {
            $alerts[] = new RebalancingAlert(
                'real_profit_cumulative_revenue',
                AlertLevel::Info,
                'Empresa do lucro real com a receita deste contrato no regime cumulativo de PIS/Cofins (art. 10 da Lei 10.833/2003): aplicadas as alíquotas cumulativas, sem créditos.',
            );
        }

        return $this->compute($input, $rates, $regime, $margin, $applicable, $alerts, $workweek);
    }

    /**
     * @param  list<RebalancingAlert>  $alerts
     */
    private function compute(
        RebalancingInput $input,
        TaxRates $rates,
        PisCofinsRegime $regime,
        string $margin,
        bool $applicable,
        array $alerts,
        ?WorkweekResult $workweek,
    ): RebalancingResult {
        $V = $input->contractValue;
        $nonCumulative = $regime === PisCofinsRegime::NonCumulative;

        $k = Decimal::fraction($this->legacy->combined($regime));
        $m = Decimal::fraction($input->materialsShare);
        $s = Decimal::fraction($input->issRate);
        $b = Decimal::fraction($input->issBaseShare);
        $f = Decimal::fraction($rates->issIcmsFactor);
        $t = Decimal::fraction($rates->combinedRate());
        $te = Decimal::fraction($rates->effectiveGovernmentRate());

        // Antes (2026)
        $pisCofinsGross = Decimal::mul($V, $k);
        $pisCofinsCredit = $nonCumulative ? Decimal::mul(Decimal::mul($V, $m), $k) : '0';
        $pisCofins = Decimal::sub($pisCofinsGross, $pisCofinsCredit);
        $issBefore = Decimal::mul(Decimal::mul($V, $b), $s);
        $burdenBefore = Decimal::add($pisCofins, $issBefore);
        $netRevenue = Decimal::sub($V, $burdenBefore);

        // Depois (ano de referência)
        $credit = Decimal::div(Decimal::mul(Decimal::mul($V, $m), $t), Decimal::add('1', $t));
        $issAfterRate = Decimal::mul(Decimal::mul($s, $f), $b);
        $denominator = Decimal::sub('1', $issAfterRate);
        $laborIncrease = $workweek?->costIncreaseExact ?? '0';

        $baseTax = Decimal::div(Decimal::sub($netRevenue, $credit), $denominator);
        $valueTax = Decimal::mul($baseTax, Decimal::add('1', $te));
        $debit = Decimal::mul($baseTax, $te);
        $issAfter = Decimal::mul($baseTax, $issAfterRate);
        $burdenAfter = Decimal::add(Decimal::sub($debit, $credit), $issAfter);

        $base = Decimal::div(Decimal::add(Decimal::sub($netRevenue, $credit), $laborIncrease), $denominator);
        $value = Decimal::mul($base, Decimal::add('1', $te));

        $taxVariation = Decimal::sub($valueTax, $V);
        $taxVariationPercent = Decimal::round(Decimal::percent(Decimal::div($taxVariation, $V)), 4);
        $variation = Decimal::sub($value, $V);
        $laborVariation = $workweek === null ? null : Decimal::sub($value, $valueTax);

        $breakEven = $this->materialsBreakEven($k, $nonCumulative, $s, $b, $t, $te, $denominator);
        $direction = $this->direction($taxVariationPercent, $margin);

        if (Decimal::cmp($credit, $debit) > 0) {
            $alerts[] = new RebalancingAlert(
                'credit_balance',
                AlertLevel::Warning,
                'Os créditos de IBS/CBS superam o débito do contrato: há saldo credor, considerado integralmente aproveitado ou ressarcido. O custo financeiro de um ressarcimento demorado não está no cálculo.',
            );
        }

        $memory = new MemoryWriter;
        $memory->header($this->header($input, $rates));
        $memory->section('Antes (2026)');
        $memory->step('Valor-base do contrato (V): %s.', Format::money($V));
        $memory->step(
            'Regime de PIS/Cofins: %s (%s) — PIS %s + Cofins %s = %s (k).',
            mb_strtolower($regime->label()),
            $this->legacy->source($regime),
            Format::percent($this->legacy->pis($regime)),
            Format::percent($this->legacy->cofins($regime)),
            Format::percent($this->legacy->combined($regime)),
        );
        $memory->step('PIS/Cofins sobre a receita = V × k = %s × %s = %s.', Format::money($V), Format::percent($this->legacy->combined($regime)), Format::money($pisCofinsGross));
        $nonCumulative
            ? $memory->step(
                'Créditos de PIS/Cofins nas aquisições = V × materiais/insumos (%s) × k = %s; PIS/Cofins líquido = %s.',
                Format::percent($input->materialsShare),
                Format::money($pisCofinsCredit),
                Format::money($pisCofins),
            )
            : $memory->step('Regime cumulativo: sem créditos de PIS/Cofins; PIS/Cofins líquido = %s.', Format::money($pisCofins));
        $memory->step(
            'ISS = V × base do ISS (%s) × alíquota (%s) = %s.',
            Format::percent($input->issBaseShare),
            Format::percent($input->issRate),
            Format::money($issBefore),
        );
        $memory->step(
            'Carga tributária efetiva antes = (PIS/Cofins líquido + ISS) ÷ V = %s (%s do valor).',
            Format::money($burdenBefore),
            Format::percent(Decimal::percent(Decimal::div($burdenBefore, $V))),
        );
        $memory->step('Receita líquida de tributos da contratada (R₀) = V − carga = %s.', Format::money($netRevenue));

        $memory->section(sprintf('Depois (%d)', $input->referenceYear));
        $memory->step(
            'IBS/CBS nominal (t): CBS %s + IBS %s = %s.',
            Format::percent($rates->cbsRate),
            Format::percent($rates->ibsRate),
            Format::percent($rates->combinedRate()),
        );
        $memory->step(
            'Redutor de compras governamentais de %s: alíquota cobrada do ente (tₑ) = %s × (1 − %s) = %s.',
            Format::percent($rates->reducer),
            Format::percent($rates->combinedRate()),
            Format::percent($rates->reducer),
            Format::percent($rates->effectiveGovernmentRate()),
        );
        $memory->step(
            'Crédito de IBS/CBS nas aquisições = V × materiais/insumos (%s) × t ÷ (1 + t) = %s (materiais a preço mantido, com IBS/CBS à alíquota cheia embutido).',
            Format::percent($input->materialsShare),
            Format::money($credit),
        );
        $memory->step(
            'ISS no ano: alíquota %s × fator de transição %s, sobre %s do valor sem IBS/CBS (o IBS/CBS não integra a base do ISS) = %s do valor sem IBS/CBS.',
            Format::percent($input->issRate),
            Format::percent($rates->issIcmsFactor),
            Format::percent($input->issBaseShare),
            Format::percent(Decimal::percent($issAfterRate)),
        );
        $memory->step(
            'Valor sem IBS/CBS que preserva R₀: B = (R₀ − crédito) ÷ (1 − ISS) = (%s − %s) ÷ %s = %s.',
            Format::money($netRevenue),
            Format::money($credit),
            Format::decimal($denominator, 6),
            Format::money($baseTax),
        );
        $memory->step(
            'Novo valor, com repasse integral do IBS/CBS ao contratante (LC 214/2025, art. 374, §1º): V₁ = B × (1 + tₑ) = %s.',
            Format::money($valueTax),
        );
        $memory->step(
            'Débito de IBS/CBS = B × tₑ = %s; ISS = %s. Carga tributária efetiva depois = (débito − crédito + ISS) ÷ V₁ = %s (%s do valor).',
            Format::money($debit),
            Format::money($issAfter),
            Format::money($burdenAfter),
            Format::percent(Decimal::percent(Decimal::div($burdenAfter, $valueTax))),
        );
        $memory->step(
            'Variação tributária = V₁ ÷ V − 1 = %s (%s).',
            Format::signedPercent($taxVariationPercent),
            Format::money($taxVariation),
        );

        if ($breakEven !== null) {
            $memory->step(
                'Ponto de equilíbrio: com %s de materiais/insumos com crédito a variação tributária seria nula; %s.',
                Format::percent($breakEven),
                Decimal::cmp($this->slope($k, $nonCumulative, $t), '0') < 0
                    ? 'acima disso, a carga cai'
                    : 'acima disso, a carga sobe',
            );
        }

        if ($workweek !== null) {
            $memory->section('Mão de obra (EC 141/2026)');
            $memory->step(
                'Acréscimo do custo de mão de obra (ΔL), sem crédito de IBS/CBS: %s (jornada %sh → %sh).',
                Format::money($laborIncrease),
                Format::decimal($workweek->previousWeeklyHours, 2),
                Format::decimal($workweek->newWeeklyHours, 2),
            );
            $memory->step(
                'Valor sem IBS/CBS que preserva R₀ e cobre ΔL: B\' = (R₀ + ΔL − crédito) ÷ (1 − ISS) = %s; V₁\' = B\' × (1 + tₑ) = %s.',
                Format::money($base),
                Format::money($value),
            );
            $memory->step(
                'Variação combinada = %s (%s): tributária %s + jornada %s.',
                Format::signedPercent(Decimal::percent(Decimal::div($variation, $V))),
                Format::money($variation),
                Format::signedPercent($taxVariationPercent),
                Format::signedPercent(Decimal::percent(Decimal::div($laborVariation, $V))),
            );
        }

        $memory->section('Conclusão');
        $memory->step(
            'Sentido: %s — %s Margem de neutralidade: ±%s p.p.',
            $direction->label(),
            $direction->legalBasis(),
            Format::decimal($margin, 4),
        );

        if ($workweek !== null) {
            $memory->step('O impacto da jornada não é reequilíbrio tributário: segue a repactuação/reequilíbrio do contrato de mão de obra (Lei 14.133/2021, arts. 124 e 135).');
        }

        if (! $applicable) {
            $memory->step('Aplicabilidade: proposta posterior à publicação da LC 214/2025; valores apenas como referência.');
        }

        return new RebalancingResult(
            calculable: true,
            applicable: $applicable,
            referenceYear: $input->referenceYear,
            scenario: $rates->scenario,
            taxParameterId: $rates->id,
            normativeStatus: $rates->normativeStatus,
            taxParameterDescription: $rates->description,
            contractValue: Decimal::round($V, 2),
            neutralMargin: $margin,
            pisCofinsRegime: $regime,
            effectiveGovernmentRate: Decimal::round($rates->effectiveGovernmentRate(), 4),
            burdenBefore: Decimal::round($burdenBefore, 2),
            burdenBeforeRate: Decimal::round(Decimal::percent(Decimal::div($burdenBefore, $V)), 4),
            burdenAfter: Decimal::round($burdenAfter, 2),
            burdenAfterRate: Decimal::round(Decimal::percent(Decimal::div($burdenAfter, $valueTax)), 4),
            taxAdjustedValue: Decimal::round($valueTax, 2),
            taxVariationAmount: Decimal::round($taxVariation, 2),
            taxVariationPercent: $taxVariationPercent,
            laborVariationAmount: $laborVariation === null ? null : Decimal::round($laborVariation, 2),
            laborVariationPercent: $laborVariation === null ? null : Decimal::round(Decimal::percent(Decimal::div($laborVariation, $V)), 4),
            newValue: Decimal::round($value, 2),
            variationAmount: Decimal::round($variation, 2),
            variationPercent: Decimal::round(Decimal::percent(Decimal::div($variation, $V)), 4),
            materialsBreakEven: $breakEven,
            direction: $direction,
            workweek: $workweek,
            alerts: $alerts,
            assumptions: $this->assumptions($workweek !== null),
            memory: $memory->lines(),
        );
    }

    /**
     * Materials share (%) at which V₁ = V, i.e. (a₀ + m·slope)·(1 + tₑ) ÷ den = 1,
     * with a₀ = 1 − k − s·b. Null when there is no sign change within 0–100%.
     */
    private function materialsBreakEven(string $k, bool $nonCumulative, string $s, string $b, string $t, string $te, string $denominator): ?string
    {
        $slope = $this->slope($k, $nonCumulative, $t);

        if (Decimal::isZero($slope)) {
            return null;
        }

        $a0 = Decimal::sub(Decimal::sub('1', $k), Decimal::mul($s, $b));
        $target = Decimal::div($denominator, Decimal::add('1', $te));
        $m = Decimal::div(Decimal::sub($target, $a0), $slope);

        if (Decimal::cmp($m, '0') < 0 || Decimal::cmp($m, '1') > 0) {
            return null;
        }

        return Decimal::round(Decimal::percent($m), 4);
    }

    /** d(R₀ − C)/dm per unit of V: PIS/Cofins credit lost minus IBS/CBS credit gained. */
    private function slope(string $k, bool $nonCumulative, string $t): string
    {
        return Decimal::sub($nonCumulative ? $k : '0', Decimal::div($t, Decimal::add('1', $t)));
    }

    private function direction(string $variationPercent, string $margin): RebalancingDirection
    {
        return match (true) {
            Decimal::cmp($variationPercent, $margin) > 0 => RebalancingDirection::ContractorRequest,
            Decimal::cmp($variationPercent, Decimal::mul($margin, '-1')) < 0 => RebalancingDirection::OfficialReduction,
            default => RebalancingDirection::Neutral,
        };
    }

    private function pisCofinsRegime(RebalancingInput $input): PisCofinsRegime
    {
        return match ($input->taxRegime) {
            TaxRegime::PresumedProfit => PisCofinsRegime::Cumulative,
            TaxRegime::RealProfit => $input->realProfitCumulativeRevenue ? PisCofinsRegime::Cumulative : PisCofinsRegime::NonCumulative,
            TaxRegime::SimplesNacional, TaxRegime::Mei => throw new InvalidSimulationInput('Simples Nacional/MEI não usa a lógica padrão de PIS/Cofins.'),
        };
    }

    /**
     * Alerts that keep the numbers but qualify them.
     *
     * @return array{0: bool, 1: list<RebalancingAlert>}
     */
    private function contextAlerts(RebalancingInput $input, TaxRates $rates): array
    {
        $alerts = [];
        $applicable = true;
        $cutoff = $this->rules->reformPublicationDate;

        if ($input->proposalDate === null) {
            $alerts[] = new RebalancingAlert(
                'proposal_date_missing',
                AlertLevel::Warning,
                sprintf(
                    'Data da proposta não informada: não foi verificado se a proposta é anterior à publicação da LC 214/2025 (%s), condição para o reequilíbrio dos arts. 373 a 377.',
                    $cutoff->format('d/m/Y'),
                ),
            );
        } elseif ($input->proposalDate->gt($cutoff)) {
            $applicable = false;
            $alerts[] = new RebalancingAlert(
                'proposal_after_reform',
                AlertLevel::Warning,
                sprintf(
                    'Proposta de %s, posterior à publicação da LC 214/2025 (%s): o preço já deveria considerar a reforma e, em regra, o reequilíbrio dos arts. 373 a 377 não se aplica. Os valores são apenas referência.',
                    $input->proposalDate->format('d/m/Y'),
                    $cutoff->format('d/m/Y'),
                ),
            );
        }

        if ($input->taxRiskAssignedToContractor) {
            $alerts[] = new RebalancingAlert(
                'risk_matrix',
                AlertLevel::Info,
                'A matriz de risco atribui o risco tributário à contratada, mas o reequilíbrio decorrente da reforma se aplica mesmo assim (LC 214/2025, art. 374, §2º).',
            );
        }

        if ($input->hasInventory) {
            $alerts[] = new RebalancingAlert(
                'inventory',
                AlertLevel::Warning,
                'Fornecimento a partir de estoques adquiridos antes da reforma: esses bens não trazem IBS/CBS destacado, então o crédito adotado (materiais × t ÷ (1 + t)) tende a estar superestimado, e o crédito específico sobre estoques da transição não está modelado. Revise o percentual de materiais com crédito.',
            );
        }

        if ($rates->isProvisional()) {
            $alerts[] = new RebalancingAlert(
                'provisional_parameter',
                AlertLevel::Warning,
                sprintf(
                    'Parâmetros do %s com status "%s" (%s). O resultado muda se os valores definitivos forem diferentes.',
                    mb_strtolower($rates->scenario->label()),
                    $rates->normativeStatus->label(),
                    rtrim($rates->legalSource, '.'),
                ),
            );
        }

        return [$applicable, $alerts];
    }

    /**
     * Situations where the standard logic does not apply: no number is produced.
     *
     * @return list<RebalancingAlert>
     */
    private function blockingAlerts(RebalancingInput $input): array
    {
        if ($input->taxRegime === null) {
            return [new RebalancingAlert(
                'missing_tax_regime',
                AlertLevel::Blocking,
                'Regime tributário da contratada não informado: sem ele não é possível apurar a carga efetiva de PIS/Cofins antes da reforma. Informe MEI, Simples Nacional, lucro presumido ou lucro real.',
            )];
        }

        if (! $input->taxRegime->isSimples()) {
            return [];
        }

        $alerts = [new RebalancingAlert(
            'simples_regime',
            AlertLevel::Blocking,
            sprintf(
                'Contratada do %s: os tributos estão embutidos no DAS, por anexo e faixa de receita, e o IBS/CBS continua dentro do DAS, fora da lógica padrão de redutor e créditos. Para calcular é preciso a alíquota efetiva do DAS e a parcela de PIS/Cofins e ISS nela (cálculo específico ainda não implementado).',
                $input->taxRegime->label(),
            ),
        )];

        if ($input->optsRegularIbsCbs) {
            $alerts[] = new RebalancingAlert(
                'hybrid_regime',
                AlertLevel::Blocking,
                'Opção pelo regime regular (híbrido) de IBS/CBS (LC 214/2025, art. 41): o IBS/CBS sai do DAS e segue a regra geral, mas a carga "antes" ainda depende da parcela de PIS/Cofins e ISS do DAS, que não foi informada.',
            );
        }

        return $alerts;
    }

    /**
     * @param  list<RebalancingAlert>  $alerts
     */
    private function notCalculable(RebalancingInput $input, TaxRates $rates, string $margin, bool $applicable, array $alerts, ?WorkweekResult $workweek): RebalancingResult
    {
        $memory = new MemoryWriter;
        $memory->header($this->header($input, $rates));
        $memory->section('Não calculado');

        foreach ($alerts as $alert) {
            if ($alert->level === AlertLevel::Blocking) {
                $memory->step('%s', $alert->message);
            }
        }

        return new RebalancingResult(
            calculable: false,
            applicable: $applicable,
            referenceYear: $input->referenceYear,
            scenario: $rates->scenario,
            taxParameterId: $rates->id,
            normativeStatus: $rates->normativeStatus,
            taxParameterDescription: $rates->description,
            contractValue: Decimal::round($input->contractValue, 2),
            neutralMargin: $margin,
            workweek: $workweek,
            alerts: $alerts,
            assumptions: [],
            memory: $memory->lines(),
        );
    }

    private function header(RebalancingInput $input, TaxRates $rates): string
    {
        return sprintf(
            'Reequilíbrio tributário — %s, ano de referência %d (competência %s). Parâmetros: %s; status: %s; fonte: %s.',
            $rates->scenario->label(),
            $input->referenceYear,
            $input->competence()->format('d/m/Y'),
            $rates->description,
            $rates->normativeStatus->label(),
            rtrim($rates->legalSource, '.'),
        );
    }

    /** @return list<string> */
    private function assumptions(bool $withLabor): array
    {
        $assumptions = [
            'Preserva-se a receita líquida de tributos da contratada (valor − tributos sobre a receita): o reequilíbrio recompõe o preço para que ela não ganhe nem perca com a troca de tributos.',
            'Materiais/insumos mantêm o preço de aquisição; com a reforma, esse preço passa a embutir IBS/CBS à alíquota cheia, integralmente creditável (crédito = materiais × t ÷ (1 + t)). No não cumulativo atual, o mesmo percentual gera crédito de PIS/Cofins.',
            'O IBS/CBS é cobrado por fora, com o redutor de compras governamentais, e repassado integralmente ao contratante (LC 214/2025, art. 374, §1º); o ISS continua por dentro e não incide sobre o IBS/CBS.',
            'Em 2026, a CBS (0,9%) e o IBS (0,1%) de teste são compensáveis com PIS/Cofins e não alteram a carga: a base de comparação é PIS/Cofins + ISS.',
            'IRPJ/CSLL e custos não afetados pela reforma do consumo ficam fora da conta; o ICMS não é modelado (em fornecimento de bens, informe ISS 0% e trate o ICMS à parte).',
            'O resultado é o preço devido ao fornecedor; a parcela de IBS/CBS destinada ao próprio ente contratante não é abatida.',
        ];

        if ($withLabor) {
            $assumptions[] = 'Mão de obra: a cobertura do posto é mantida e o custo cresce na proporção das horas (jornada da CCT ÷ nova jornada), sem redução salarial; mão de obra não gera crédito de IBS/CBS nem de PIS/Cofins.';
        }

        return $assumptions;
    }

    private function assertCompatible(RebalancingInput $input, TaxRates $rates, ?WorkweekResult $workweek): void
    {
        if ($rates->scenario !== $input->scenario || ! $rates->covers($input->competence())) {
            throw new InvalidSimulationInput(sprintf(
                'Os parâmetros informados (%s, vigência a partir de %s) não correspondem ao %s de %d.',
                $rates->scenario->label(),
                $rates->validFrom->format('d/m/Y'),
                mb_strtolower($input->scenario->label()),
                $input->referenceYear,
            ));
        }

        if ($workweek !== null && Decimal::cmp($workweek->laborCostBefore, $input->contractValue) > 0) {
            throw new InvalidSimulationInput('O custo de mão de obra não pode ser maior que o valor-base do contrato.');
        }
    }
}
