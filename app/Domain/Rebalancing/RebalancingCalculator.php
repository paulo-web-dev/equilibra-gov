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
 * EFFECTIVE tax burden — never a rate swap — following the price model of
 * the Acórdão 3.290/2026-TCU-Plenário, Apêndice B (Tabela B.1).
 *
 * Price = K × custos diretos (C) + tributos. Per unit of C, with μ = share of
 * C in materials, i = ICMS embedded in materials, k = PIS+Cofins, s·b = ISS on
 * the price, f = ISS phase-out factor of the year, t = CBS+IBS, tₑ = t(1 − redutor):
 *
 *   2026:  P₀ (1 − s·b)(1 − k) = K − c₂₆          c₂₆ = k·(1 − i)·μ (não cumulativo; 0 no cumulativo)
 *   ano:   A₁ = K − cr                            cr  = (1 − i)·μ·t ÷ (1 + t)
 *          P₁ = A₁·(1 + tₑ) ÷ (1 − s·f·b)                     ISS com IBS/CBS na base
 *          P₁ = A₁·(1 + tₑ·(1 − s·f·b)) ÷ (1 − s·f·b)          ISS sem IBS/CBS na base
 *
 * PIS/Cofins of 2026 is levied on the price net of ISS; IBS/CBS on the price
 * net of ISS and of itself. The contract value V fixes C = V(1 − s·b)(1 − k) ÷ (K − c₂₆).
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

        if (! $input->issBaseRuleConfirmed && ! Decimal::isZero($input->issRate)) {
            $other = $this->model($input, $rates, $regime, ! $input->issIncludesIbsCbs, '0');
            $alerts[] = new RebalancingAlert(
                'iss_base_unconfirmed',
                AlertLevel::Warning,
                sprintf(
                    'Premissa não confirmada: %s (%s). Confirme com a Fazenda municipal; com a premissa oposta (%s), a variação tributária seria %s.',
                    $this->issBaseLabel($input->issIncludesIbsCbs),
                    $input->issBaseRuleSource ?? 'padrão do Acórdão 3.290/2026',
                    $this->issBaseLabel(! $input->issIncludesIbsCbs),
                    Format::signedPercent(Decimal::percent(Decimal::sub(Decimal::div($other['P1'], $input->contractValue), '1'))),
                ),
            );
        }

        return $this->compute($input, $rates, $regime, $margin, $applicable, $alerts, $workweek);
    }

    /**
     * The Acórdão price model, in R$. Pure function of the inputs.
     *
     * @return array<string, string>
     */
    private function model(RebalancingInput $input, TaxRates $rates, PisCofinsRegime $regime, bool $issWithIbs, string $laborIncrease): array
    {
        $V = $input->contractValue;
        $K = $this->markup($input);
        $k = Decimal::fraction($this->legacy->combined($regime));
        $mu = Decimal::fraction($input->materialsShare);
        $exIcms = Decimal::sub('1', Decimal::fraction($this->materialsIcms($input)));
        $s = Decimal::fraction($input->issRate);
        $b = Decimal::fraction($input->issBaseShare);
        $f = Decimal::fraction($rates->issIcmsFactor);
        $t = Decimal::fraction($rates->combinedRate());
        $te = Decimal::fraction($rates->effectiveGovernmentRate());
        $nonCumulative = $regime === PisCofinsRegime::NonCumulative;

        // 2026 — per unit of direct cost
        $sb = Decimal::mul($s, $b);
        $c26 = $nonCumulative ? Decimal::mul(Decimal::mul($k, $exIcms), $mu) : '0';
        $D0 = Decimal::mul(Decimal::sub('1', $sb), Decimal::sub('1', $k));
        $C = Decimal::div(Decimal::mul($V, $D0), Decimal::sub($K, $c26));

        $iss0 = Decimal::mul($sb, $V);
        $pisCofinsGross = Decimal::mul(Decimal::mul($k, Decimal::sub('1', $sb)), $V);
        $pisCofinsCredit = Decimal::mul($c26, $C);
        $pisCofins = Decimal::sub($pisCofinsGross, $pisCofinsCredit);

        // Reference year
        $cr = Decimal::div(Decimal::mul(Decimal::mul($exIcms, $mu), $t), Decimal::add('1', $t));
        $s1 = Decimal::mul($sb, $f);
        $g = $issWithIbs
            ? Decimal::div(Decimal::add('1', $te), Decimal::sub('1', $s1))
            : Decimal::div(Decimal::add('1', Decimal::mul($te, Decimal::sub('1', $s1))), Decimal::sub('1', $s1));

        $A1 = Decimal::mul($C, Decimal::sub($K, $cr));
        $P1 = Decimal::mul($A1, $g);
        $debit = Decimal::mul($te, $A1);
        $credit = Decimal::mul($cr, $C);
        $iss1 = $issWithIbs ? Decimal::mul($s1, $P1) : Decimal::mul($s1, Decimal::sub($P1, $debit));

        // Labor: the increase is a share of the 2026 price; K·ΔL = ΔL_price × D0.
        $P1Combined = Decimal::add($P1, Decimal::mul(Decimal::mul($laborIncrease, $D0), $g));

        // Break-even μ*: g·D0·(K − μα) = K − μβ
        $alpha = Decimal::div(Decimal::mul($exIcms, $t), Decimal::add('1', $t));
        $beta = $nonCumulative ? Decimal::mul($k, $exIcms) : '0';
        $gD0 = Decimal::mul($g, $D0);
        $den = Decimal::sub($beta, Decimal::mul($gD0, $alpha));
        $breakEven = Decimal::isZero($den) ? '' : Decimal::div(Decimal::mul($K, Decimal::sub('1', $gD0)), $den);

        return [
            'K' => $K, 's1' => $s1, 'C' => $C, 'materials' => Decimal::mul($mu, $C),
            'iss0' => $iss0, 'pisCofinsGross' => $pisCofinsGross, 'pisCofinsCredit' => $pisCofinsCredit, 'pisCofins' => $pisCofins,
            'burden0' => Decimal::add($iss0, $pisCofins),
            'A1' => $A1, 'P1' => $P1, 'debit' => $debit, 'credit' => $credit, 'iss1' => $iss1,
            'burden1' => Decimal::add(Decimal::sub($debit, $credit), $iss1),
            'P1Combined' => $P1Combined,
            'breakEven' => $breakEven,
        ];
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
        $laborIncrease = $workweek?->costIncreaseExact ?? '0';
        $m = $this->model($input, $rates, $regime, $input->issIncludesIbsCbs, $laborIncrease);
        $nonCumulative = $regime === PisCofinsRegime::NonCumulative;
        $issFormula = $input->issIncludesIbsCbs ? '(1 + tₑ) ÷ (1 − ISS)' : '(1 + tₑ × (1 − ISS)) ÷ (1 − ISS)';

        $taxVariation = Decimal::sub($m['P1'], $V);
        $taxVariationPercent = Decimal::round(Decimal::percent(Decimal::div($taxVariation, $V)), 4);
        $variation = Decimal::sub($m['P1Combined'], $V);
        $laborVariation = $workweek === null ? null : Decimal::sub($m['P1Combined'], $m['P1']);
        $breakEven = $m['breakEven'] !== '' && Decimal::cmp($m['breakEven'], '0') >= 0 && Decimal::cmp($m['breakEven'], '1') <= 0
            ? Decimal::round(Decimal::percent($m['breakEven']), 4)
            : null;
        $direction = $this->direction($taxVariationPercent, $margin);

        if (Decimal::cmp($m['credit'], $m['debit']) > 0) {
            $alerts[] = new RebalancingAlert(
                'credit_balance',
                AlertLevel::Warning,
                'Os créditos de IBS/CBS superam o débito do contrato: há saldo credor, considerado integralmente aproveitado ou ressarcido. O custo financeiro de um ressarcimento demorado não está no cálculo.',
            );
        }

        $memory = new MemoryWriter;
        $memory->header($this->header($input, $rates));
        $memory->header(sprintf(
            'Método e premissas: %s — preço = K × custos diretos + tributos; K = %s; ICMS embutido nos materiais em 2026 = %s; %s (%s; %s).',
            $this->rules->methodSource,
            Format::decimal($m['K'], 4),
            Format::percent($this->materialsIcms($input)),
            $this->issBaseLabel($input->issIncludesIbsCbs),
            $input->issBaseRuleSource ?? 'padrão do Acórdão 3.290/2026',
            $input->issBaseRuleConfirmed ? 'confirmada pelo município' : 'não confirmada',
        ));

        $memory->section('Antes (2026)');
        $memory->step('Valor-base do contrato (V = P₀): %s.', Format::money($V));
        $memory->step(
            'Regime de PIS/Cofins: %s (%s) — PIS %s + Cofins %s = %s (k).',
            mb_strtolower($regime->label()),
            $this->legacy->source($regime),
            Format::percent($this->legacy->pis($regime)),
            Format::percent($this->legacy->cofins($regime)),
            Format::percent($this->legacy->combined($regime)),
        );
        $memory->step(
            'ISS = V × base do ISS (%s) × alíquota (%s) = %s.',
            Format::percent($input->issBaseShare),
            Format::percent($input->issRate),
            Format::money($m['iss0']),
        );
        $memory->step('PIS/Cofins sobre o preço sem ISS = (V − ISS) × k = %s.', Format::money($m['pisCofinsGross']));
        $memory->step(
            'Custos diretos implícitos no preço: C = V × (1 − ISS) × (1 − k) ÷ (K − créditos) = %s; materiais/insumos = %s dos custos diretos = %s.',
            Format::money($m['C']),
            Format::percent($input->materialsShare),
            Format::money($m['materials']),
        );
        $nonCumulative
            ? $memory->step(
                'Créditos de PIS/Cofins sobre os materiais sem ICMS = materiais × (1 − %s) × k = %s; PIS/Cofins líquido = %s.',
                Format::percent($this->materialsIcms($input)),
                Format::money($m['pisCofinsCredit']),
                Format::money($m['pisCofins']),
            )
            : $memory->step('Regime cumulativo: materiais não geram crédito de PIS/Cofins; PIS/Cofins líquido = %s.', Format::money($m['pisCofins']));
        $memory->step(
            'Carga tributária efetiva antes = (ISS + PIS/Cofins líquido) ÷ V = %s (%s do valor).',
            Format::money($m['burden0']),
            Format::percent(Decimal::percent(Decimal::div($m['burden0'], $V))),
        );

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
            'Crédito de IBS/CBS: o material mantém o preço; o PIS/Cofins nele embutido dá lugar ao IBS/CBS, creditável sobre o valor sem ICMS: materiais × (1 − %s) × t ÷ (1 + t) = %s.',
            Format::percent($this->materialsIcms($input)),
            Format::money($m['credit']),
        );
        $memory->step('Valor sem IBS/CBS e sem ISS que preserva K × custos diretos: A₁ = K × C − crédito = %s.', Format::money($m['A1']));
        $memory->step(
            'ISS no ano: %s × fator de transição %s × base %s = %s, %s.',
            Format::percent($input->issRate),
            Format::percent($rates->issIcmsFactor),
            Format::percent($input->issBaseShare),
            Format::percent(Decimal::percent($m['s1'])),
            $this->issBaseLabel($input->issIncludesIbsCbs),
        );
        $memory->step(
            'Novo valor, com repasse integral do IBS/CBS ao contratante (LC 214/2025, art. 374, §1º): V₁ = A₁ × %s = %s.',
            $issFormula,
            Format::money($m['P1']),
        );
        $memory->step(
            'Débito de IBS/CBS = A₁ × tₑ = %s; ISS = %s. Carga tributária efetiva depois = (débito − crédito + ISS) ÷ V₁ = %s (%s do valor).',
            Format::money($m['debit']),
            Format::money($m['iss1']),
            Format::money($m['burden1']),
            Format::percent(Decimal::percent(Decimal::div($m['burden1'], $m['P1']))),
        );
        $memory->step('Variação tributária = V₁ ÷ V − 1 = %s (%s).', Format::signedPercent($taxVariationPercent), Format::money($taxVariation));

        if ($breakEven !== null) {
            $memory->step(
                'Ponto de virada: com %s dos custos diretos em materiais/insumos a variação tributária seria nula; acima disso, %s.',
                Format::percent($breakEven),
                $nonCumulative ? 'a carga sobe' : 'a carga cai',
            );
        }

        $laborCurrentRegime = null;

        if ($workweek !== null) {
            $laborCurrentRegime = Decimal::round(Decimal::percent(Decimal::div($laborIncrease, $V)), 4);
            $memory->section('Mão de obra (EC 141/2026)');
            $memory->step(
                'Parcela do preço em mão de obra %s × variação de horas %s = ΔL %s (%s do valor no regime atual).',
                Format::money($workweek->laborCostBefore),
                Format::signedPercent($workweek->hoursVariationPercent),
                Format::money($laborIncrease),
                Format::signedPercent($laborCurrentRegime),
            );
            $memory->step(
                'No regime novo, o custo direto adicional (ΔL × (1 − ISS) × (1 − k) ÷ K) recebe o mesmo K, IBS/CBS e ISS: V₁\' = V₁ + ΔL × (1 − ISS) × (1 − k) × %s = %s.',
                $issFormula,
                Format::money($m['P1Combined']),
            );
            $memory->step(
                'Variação combinada = %s (%s): tributária %s + jornada %s.',
                Format::signedPercent(Decimal::percent(Decimal::div($variation, $V))),
                Format::money($variation),
                Format::signedPercent($taxVariationPercent),
                Format::signedPercent(Decimal::percent(Decimal::div($laborVariation, $V))),
            );

            // (1 + τ)(1 + λ) − 1: applies the contract's tax factor — including the
            // materials credit — to labor, which generates no credit. Comparison only.
            $multiplicative = Decimal::sub(
                Decimal::mul(Decimal::div($m['P1'], $V), Decimal::add('1', Decimal::div($laborIncrease, $V))),
                '1',
            );
            $memory->step(
                'Para comparação: a conta multiplicativa (1 + variação tributária) × (1 + jornada no regime atual) − 1 dá %s (%s). Não é a adotada: ela aplica à mão de obra o fator tributário do contrato inteiro, inclusive o efeito dos créditos dos materiais, que a mão de obra não gera.',
                Format::signedPercent(Decimal::round(Decimal::percent($multiplicative), 4)),
                Format::money(Decimal::round(Decimal::mul($multiplicative, $V), 2)),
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
            markup: Decimal::round($m['K'], 4),
            materialsIcmsRate: Decimal::round($this->materialsIcms($input), 4),
            issIncludesIbsCbs: $input->issIncludesIbsCbs,
            pisCofinsRegime: $regime,
            effectiveGovernmentRate: Decimal::round($rates->effectiveGovernmentRate(), 4),
            burdenBefore: Decimal::round($m['burden0'], 2),
            burdenBeforeRate: Decimal::round(Decimal::percent(Decimal::div($m['burden0'], $V)), 4),
            burdenAfter: Decimal::round($m['burden1'], 2),
            burdenAfterRate: Decimal::round(Decimal::percent(Decimal::div($m['burden1'], $m['P1'])), 4),
            taxAdjustedValue: Decimal::round($m['P1'], 2),
            taxVariationAmount: Decimal::round($taxVariation, 2),
            taxVariationPercent: $taxVariationPercent,
            laborVariationAmount: $laborVariation === null ? null : Decimal::round($laborVariation, 2),
            laborVariationPercent: $laborVariation === null ? null : Decimal::round(Decimal::percent(Decimal::div($laborVariation, $V)), 4),
            laborCurrentRegimePercent: $laborCurrentRegime,
            newValue: Decimal::round($m['P1Combined'], 2),
            variationAmount: Decimal::round($variation, 2),
            variationPercent: Decimal::round(Decimal::percent(Decimal::div($variation, $V)), 4),
            materialsBreakEven: $breakEven,
            direction: $direction,
            workweek: $workweek,
            alerts: $alerts,
            assumptions: $this->assumptions($workweek !== null),
            memory: $memory->lines(),
            costSheet: $this->costSheet($m, $V),
        );
    }

    private function markup(RebalancingInput $input): string
    {
        return $input->markup ?? $this->rules->defaultMarkup;
    }

    private function materialsIcms(RebalancingInput $input): string
    {
        return $input->materialsIcmsRate ?? $this->rules->defaultMaterialsIcmsRate;
    }

    private function issBaseLabel(bool $withIbs): string
    {
        return $withIbs ? 'ISS com IBS/CBS na base' : 'ISS sem IBS/CBS na base';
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
            default => throw new InvalidSimulationInput('Regime sem lógica padrão de PIS/Cofins.'),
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
                'O contrato (cláusula ou matriz de riscos) atribui os tributos ou o risco tributário à contratada, mas o reequilíbrio decorrente da reforma se aplica mesmo assim (LC 214/2025, art. 374, §2º).',
            );
        }

        if ($input->hasInventory) {
            $alerts[] = new RebalancingAlert(
                'inventory',
                AlertLevel::Warning,
                'Fornecimento a partir de estoques adquiridos antes da reforma: esses bens não trazem IBS/CBS destacado, então o crédito adotado tende a estar superestimado, e o crédito específico sobre estoques da transição não está modelado. Revise o percentual de materiais com crédito.',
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
            issIncludesIbsCbs: $input->issIncludesIbsCbs,
            workweek: $workweek,
            alerts: $alerts,
            assumptions: [],
            memory: $memory->lines(),
        );
    }

    /**
     * The price split in its parts, before and after, from the same model:
     * V = C + (K − 1)·C + ISS + PIS/Cofins − créditos de PIS/Cofins;
     * V₁ = C + (K − 1)·C + ISS₁ + débito de IBS/CBS − crédito de IBS/CBS.
     * Each line is rounded on its own (the parts may differ from the price by cents).
     *
     * @param  array<string, string>  $m
     * @return array<string, array<string, string>>
     */
    private function costSheet(array $m, string $V): array
    {
        $indirect = Decimal::mul(Decimal::sub($m['K'], '1'), $m['C']);
        $money = fn (string $value) => Decimal::round($value, 2);

        return [
            'before' => [
                'direct_costs' => $money($m['C']),
                'materials' => $money($m['materials']),
                'indirect_and_profit' => $money($indirect),
                'iss' => $money($m['iss0']),
                'pis_cofins' => $money($m['pisCofinsGross']),
                'ibs_cbs' => '0.00',
                'credits' => $money($m['pisCofinsCredit']),
                'price' => $money($V),
                'burden' => $money($m['burden0']),
            ],
            'after' => [
                'direct_costs' => $money($m['C']),
                'materials' => $money($m['materials']),
                'indirect_and_profit' => $money($indirect),
                'iss' => $money($m['iss1']),
                'pis_cofins' => '0.00',
                'ibs_cbs' => $money($m['debit']),
                'credits' => $money($m['credit']),
                'price' => $money($m['P1']),
                'burden' => $money($m['burden1']),
            ],
        ];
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
            'Formação de preço do Acórdão 3.290/2026-TCU-Plenário (Apêndice B): preço = K × custos diretos + tributos; o reequilíbrio preserva K × custos diretos (líquidos de créditos).',
            'O percentual de materiais/insumos é sobre os custos diretos, não sobre o preço.',
            'Em 2026, o PIS/Cofins incide sobre o preço sem ISS; no não cumulativo, gera crédito sobre os materiais sem ICMS.',
            'Na reforma, o material mantém o preço: o PIS/Cofins nele embutido dá lugar ao IBS/CBS, creditável à alíquota cheia sobre o valor sem ICMS (o ICMS segue até 2028).',
            'O IBS/CBS é cobrado por fora, sobre o preço sem ISS, com o redutor de compras governamentais, e repassado integralmente ao contratante (LC 214/2025, art. 374, §1º).',
            'Em 2026, a CBS (0,9%) e o IBS (0,1%) de teste são compensáveis com PIS/Cofins e não alteram a carga.',
            'IRPJ/CSLL e custos não afetados pela reforma do consumo ficam fora da conta; o ICMS do próprio contrato (fornecimento de bens) não é modelado.',
            'O resultado é o preço devido ao fornecedor; a parcela de IBS/CBS destinada ao próprio ente contratante não é abatida.',
        ];

        if ($withLabor) {
            $assumptions[] = 'Mão de obra: o valor informado é a parcela do preço atribuída à mão de obra (com encargos, K e tributos); a cobertura do posto é mantida e o custo cresce na proporção das horas, sem redução salarial; mão de obra não gera crédito.';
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
            throw new InvalidSimulationInput('A parcela de mão de obra não pode ser maior que o valor-base do contrato.');
        }
    }
}
