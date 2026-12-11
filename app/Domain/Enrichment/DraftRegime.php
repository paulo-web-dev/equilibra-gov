<?php

namespace App\Domain\Enrichment;

use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\Data\RegimeCandidate;
use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Enums\TaxRegime;

/**
 * Regime of a consolidated set of documents, with the priority of the draft:
 * Receita (Simples/MEI) > BDI > ECF > IA. The candidates come from the field
 * values themselves (PIS/Cofins of the BDI, regime read by the AI), so the
 * multi-document command and the stored draft reach the same answer. The
 * alerts include the Receita ones (e.g. presumido × real to choose).
 */
final class DraftRegime
{
    /**
     * @param  array<string, string|null>  $values  consolidated field values
     * @param  ?Confidence  $aiConfidence  confidence of the regime read by the AI
     * @param  string  $aiDetail  where the AI read it
     * @return array{0: ?RegimeCandidate, 1: list<RebalancingAlert>}
     */
    public static function resolve(
        array $values,
        ?Confidence $aiConfidence = null,
        string $aiDetail = 'Lido no documento',
        ?CompanyRegistration $company = null,
    ): array {
        [$bdi, $alerts] = BdiRegime::suggest($values['pis_rate'] ?? null, $values['cofins_rate'] ?? null, $values['pis_cofins_rate'] ?? null);

        $read = TaxRegime::tryFrom((string) ($values['contractor_tax_regime'] ?? ''));
        $ai = $read === null ? null : new RegimeCandidate($read, FieldSource::Ai, $aiDetail, $aiConfidence);

        $registry = $company === null ? null : RegimeFromRegistry::decide($company);
        [$chosen, $resolverAlerts] = RegimeResolver::resolve($registry, $company, $bdi, $ai);

        return [$chosen, [...($registry->alerts ?? []), ...$alerts, ...$resolverAlerts]];
    }
}
