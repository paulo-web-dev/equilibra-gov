<?php

namespace App\Domain\Rebalancing\Data;

use App\Domain\Rebalancing\Exceptions\InvalidSimulationInput;
use App\Domain\Support\Dates;
use App\Domain\Support\Decimal;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Everything the tax rebalancing needs about one contract. Percentages are
 * percentage points ("10" = 10%); money is a decimal string ("1500000.00").
 * Validated on construction: an instance is always computable input.
 */
final readonly class RebalancingInput
{
    public const FIRST_YEAR = 2027;

    public const LAST_YEAR = 2033;

    /** LC 116/2003, art. 8º, II. */
    private const MAX_ISS_RATE = '5';

    public ?CarbonImmutable $proposalDate;

    public function __construct(
        /** Valor-base: saldo a executar, valor global ou mensal — the result is in the same base. */
        public string $contractValue,
        /** Null = not informed: the engine reports it instead of assuming a regime. */
        public ?TaxRegime $taxRegime,
        /** % of the DIRECT COSTS spent on materials/inputs that generate IBS/CBS credit (not % of the price). */
        public string $materialsShare,
        /** ISS rate (%); 0 when the object is not a service. */
        public string $issRate,
        public int $referenceYear,
        public TaxScenario $scenario,
        CarbonInterface|string|null $proposalDate = null,
        /** % of the price that forms the ISS base (e.g. construção civil deducts materials). */
        public string $issBaseShare = '100',
        /** Simples Nacional opting for the regular IBS/CBS regime ("híbrido", LC 214/2025, art. 41). */
        public bool $optsRegularIbsCbs = false,
        /** Goods supplied from inventory acquired before the reform. */
        public bool $hasInventory = false,
        /** Risk matrix assigns the tax risk to the contractor (still rebalanced: art. 374, §2º). */
        public bool $taxRiskAssignedToContractor = false,
        /** Lucro real whose revenue stays cumulative (art. 10 da Lei 10.833/2003). */
        public bool $realProfitCumulativeRevenue = false,
        /** Overrides the configured neutral margin (p.p.). */
        public ?string $neutralMargin = null,
        /** K = 1 + custos indiretos + lucro (null = default of the Acórdão premises). */
        public ?string $markup = null,
        /** ICMS embedded in material purchases in 2026, % (null = default). */
        public ?string $materialsIcmsRate = null,
        /** ISS charged on the price including IBS/CBS ("ISS com"), per municipality. */
        public bool $issIncludesIbsCbs = true,
        /** The municipal treasury confirmed the ISS base rule. */
        public bool $issBaseRuleConfirmed = false,
        /** Where the ISS base rule came from (municipality, default…). */
        public ?string $issBaseRuleSource = null,
    ) {
        $this->assertMoney($contractValue);
        $this->assertPercent($materialsShare, 'O percentual dos custos diretos em materiais/insumos deve estar entre 0 e 100.', allowZero: true);
        $this->assertPercent($issBaseShare, 'O percentual da base do ISS deve ser maior que 0 e no máximo 100.', allowZero: false);

        if (! Decimal::isValid($issRate) || Decimal::cmp($issRate, '0') < 0 || Decimal::cmp($issRate, self::MAX_ISS_RATE) > 0) {
            throw new InvalidSimulationInput('A alíquota do ISS deve estar entre 0% e 5% (LC 116/2003, art. 8º).');
        }

        if ($referenceYear < self::FIRST_YEAR || $referenceYear > self::LAST_YEAR) {
            throw new InvalidSimulationInput(sprintf(
                'O ano de referência deve estar entre %d e %d (2026 é a base de comparação).',
                self::FIRST_YEAR,
                self::LAST_YEAR,
            ));
        }

        if ($neutralMargin !== null && (! Decimal::isValid($neutralMargin) || Decimal::cmp($neutralMargin, '0') < 0)) {
            throw new InvalidSimulationInput('A margem de neutralidade deve ser um número não negativo (pontos percentuais).');
        }

        if ($markup !== null && (! Decimal::isValid($markup) || Decimal::cmp($markup, '1') < 0)) {
            throw new InvalidSimulationInput('O fator K (custos indiretos + lucro) deve ser maior ou igual a 1 (ex.: 1.15).');
        }

        if ($materialsIcmsRate !== null && (! Decimal::isValid($materialsIcmsRate) || Decimal::cmp($materialsIcmsRate, '0') < 0 || Decimal::cmp($materialsIcmsRate, '100') >= 0)) {
            throw new InvalidSimulationInput('O ICMS embutido nos materiais deve estar entre 0% e menos de 100%.');
        }

        if ($optsRegularIbsCbs && $taxRegime?->isSimples() !== true) {
            throw new InvalidSimulationInput('A opção pelo regime regular (híbrido) de IBS/CBS só se aplica ao Simples Nacional ou MEI.');
        }

        if ($realProfitCumulativeRevenue && $taxRegime !== TaxRegime::RealProfit) {
            throw new InvalidSimulationInput('Receita no regime cumulativo (art. 10 da Lei 10.833/2003) só se informa para empresa do lucro real.');
        }

        $this->proposalDate = $proposalDate === null ? null : (Dates::parse($proposalDate)
            ?? throw new InvalidSimulationInput('A data da proposta deve estar no formato AAAA-MM-DD.'));
    }

    /** Competência used to look up parameters: 1º de janeiro do ano de referência. */
    public function competence(): CarbonImmutable
    {
        return CarbonImmutable::create($this->referenceYear, 1, 1);
    }

    private function assertMoney(string $value): void
    {
        if (! Decimal::isValid($value) || Decimal::cmp($value, '0') <= 0) {
            throw new InvalidSimulationInput('O valor-base do contrato deve ser positivo, com ponto decimal (ex.: 1500000.00).');
        }
    }

    private function assertPercent(string $value, string $message, bool $allowZero): void
    {
        if (! Decimal::isValid($value)
            || Decimal::cmp($value, '100') > 0
            || ($allowZero ? Decimal::cmp($value, '0') < 0 : Decimal::cmp($value, '0') <= 0)) {
            throw new InvalidSimulationInput($message);
        }
    }
}
