<?php

namespace App\Domain\Enrichment;

use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\Data\RegimeDecision;
use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Enums\AlertLevel;
use App\Enums\TaxRegime;

/**
 * Reads the regime out of the Receita registry. Only the Simples Nacional
 * and MEI options are informed there; lucro presumido × lucro real comes from
 * lower-priority sources (BDI, ECF, IA — see RegimeResolver), always subject
 * to review.
 */
final class RegimeFromRegistry
{
    public static function decide(CompanyRegistration $company): RegimeDecision
    {
        $alerts = [];
        $on = self::br($company->consultedOn());

        if ($company->isActive() === false) {
            $since = $company->registrationStatusDate === null ? '' : ' desde '.self::br($company->registrationStatusDate);
            $alerts[] = new RebalancingAlert('cnpj_not_active', AlertLevel::Warning,
                "Situação cadastral do CNPJ na Receita: {$company->registrationStatus}{$since} (consulta em {$on}). Confira se a contratada está regular para executar o contrato.");
        }

        if ($company->meiOpted === true) {
            return new RegimeDecision(TaxRegime::Mei, false,
                'MEI'.self::since($company->meiSince).", segundo a {$company->source} (consulta em {$on})", $alerts);
        }

        if ($company->simplesOpted === true) {
            return new RegimeDecision(TaxRegime::SimplesNacional, false,
                'optante pelo Simples Nacional'.self::since($company->simplesSince).", segundo a {$company->source} (consulta em {$on})", $alerts);
        }

        if ($company->simplesOpted === false) {
            $message = "Segundo a {$company->source} (consulta em {$on}), a contratada não é optante do Simples Nacional nem MEI. "
                .'A Receita não informa se a empresa é do lucro presumido ou do lucro real: confirme o regime na conferência (quando possível, ele vem pré-preenchido pelo BDI do contrato ou pela ECF).';

            if ($company->simplesUntil !== null) {
                $message .= ' Ela foi do Simples Nacional até '.self::br($company->simplesUntil).'.';
            }

            $alerts[] = new RebalancingAlert('regime_choice_required', AlertLevel::Warning, $message);

            return new RegimeDecision(null, true, "não optante do Simples Nacional nem MEI, segundo a {$company->source} (consulta em {$on})", $alerts);
        }

        $alerts[] = new RebalancingAlert('simples_option_unknown', AlertLevel::Warning,
            "A consulta à {$company->source} (em {$on}) não informou se a contratada é optante do Simples Nacional ou MEI: confirme o regime com a contratada.");

        return new RegimeDecision(null, false, "opção pelo Simples não informada pela {$company->source} (consulta em {$on})", $alerts);
    }

    /** Y-m-d → dd/mm/aaaa. */
    public static function br(string $date): string
    {
        $parts = explode('-', substr($date, 0, 10));

        return count($parts) === 3 ? "{$parts[2]}/{$parts[1]}/{$parts[0]}" : $date;
    }

    private static function since(?string $date): string
    {
        return $date === null ? '' : ' desde '.self::br($date);
    }
}
