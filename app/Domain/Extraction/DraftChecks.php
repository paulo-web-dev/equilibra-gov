<?php

namespace App\Domain\Extraction;

use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Enums\AlertLevel;

/**
 * Alerts about what the documents say, shown on the draft before the review
 * (the engine repeats the legal ones in the analysis).
 */
final class DraftChecks
{
    /**
     * @param  array<string, string|null>  $values  field key → current value
     * @param  array<string, string|null>  $evidence  field key → reason or excerpt that supports it
     * @return list<RebalancingAlert>
     */
    public static function alerts(array $values, array $evidence = []): array
    {
        $alerts = [];

        if (($values['tax_risk_assigned_to_contractor'] ?? null) === 'true') {
            $basis = self::shorten($evidence['tax_risk_assigned_to_contractor'] ?? null);

            $alerts[] = new RebalancingAlert('tax_risk_on_contractor', AlertLevel::Info,
                'O contrato atribui os tributos (ou o risco tributário) à contratada'.($basis === null ? '' : " ({$basis})")
                .'. Isso não afasta o reequilíbrio da reforma tributária: o art. 374, §2º, da LC 214/2025 garante-o mesmo assim.');
        }

        return $alerts;
    }

    private static function shorten(?string $text): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        if ($text === '') {
            return null;
        }

        return mb_strlen($text) > 200 ? rtrim(mb_substr($text, 0, 199)).'…' : rtrim($text, '. ');
    }
}
