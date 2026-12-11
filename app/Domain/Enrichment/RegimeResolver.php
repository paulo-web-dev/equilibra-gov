<?php

namespace App\Domain\Enrichment;

use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\Data\RegimeCandidate;
use App\Domain\Enrichment\Data\RegimeDecision;
use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Enums\AlertLevel;
use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Enums\TaxRegime;

/**
 * Which source sets the contractor's tax regime. Priority:
 *
 *   usuário > Receita (Simples/MEI) > BDI do contrato > ECF > IA
 *
 * The user's value is never replaced (handled by the caller). When the
 * Receita says the company is outside the Simples, no lower source may
 * propose Simples or MEI. BDI × ECF divergence is flagged.
 */
final class RegimeResolver
{
    /**
     * @param  RegimeDecision|null  $registry  null when the registry was not consulted / unavailable
     * @return array{0: ?RegimeCandidate, 1: list<RebalancingAlert>}
     */
    public static function resolve(
        ?RegimeDecision $registry,
        ?CompanyRegistration $company,
        ?RegimeCandidate $bdi,
        ?RegimeCandidate $ai,
    ): array {
        if ($registry?->regime !== null) {
            return [new RegimeCandidate($registry->regime, FieldSource::Registry, ucfirst($registry->basis), Confidence::High), []];
        }

        $ecf = $company === null ? null : self::fromEcf($company);
        $alerts = [];

        if ($bdi !== null && $ecf !== null && $bdi->regime !== $ecf->regime) {
            $alerts[] = new RebalancingAlert('bdi_ecf_diverge', AlertLevel::Warning,
                "O BDI do contrato sugere {$bdi->regime->label()}, mas a ECF entregue à Receita indica {$ecf->regime->label()} ({$ecf->detail}). Prevalece o BDI; confirme o regime com a contratada.");
        }

        $notSimples = $registry?->notSimples === true;
        $allowed = fn (?RegimeCandidate $c) => $c !== null && ! ($notSimples && $c->regime->isSimples());

        foreach ([$bdi, $ecf, $ai] as $candidate) {
            if ($allowed($candidate)) {
                return [$candidate, $alerts];
            }
        }

        return [null, $alerts];
    }

    /** The latest forma de tributação declared in the ECF, when it maps to a regime. */
    public static function fromEcf(CompanyRegistration $company): ?RegimeCandidate
    {
        if ($company->declaredTaxation === []) {
            return null;
        }

        $latest = $company->declaredTaxation[array_key_last($company->declaredTaxation)];
        $form = strtoupper($latest['form']);

        $regime = match (true) {
            str_contains($form, 'PRESUMIDO') => TaxRegime::PresumedProfit,
            str_contains($form, 'REAL') => TaxRegime::RealProfit,
            default => null, // arbitrado, imune, isenta: no regime to propose
        };

        if ($regime === null) {
            return null;
        }

        return new RegimeCandidate($regime, FieldSource::RegistryEcf,
            "Forma de tributação declarada na ECF do ano-calendário {$latest['year']}: {$latest['form']} ({$company->source}, consulta em ".RegimeFromRegistry::br($company->consultedOn()).'). Dado de ano anterior: confirme',
            Confidence::Low);
    }
}
