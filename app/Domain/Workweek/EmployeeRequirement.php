<?php

namespace App\Domain\Workweek;

use App\Enums\TaxRegime;

/**
 * Whether the workweek stages (EC 141/2026) apply to the contractor's labor.
 *
 * The constitutional limit protects employees: an MEI or a Simples Nacional
 * contractor doing the work without an employee has no working hours to
 * reduce. For these regimes the calculation only runs when the contract says
 * there is an employee in the execution; "no" or "not informed" leaves the
 * workweek out and asks for the information. An MEI may hire one employee
 * only (LC 123/2006, art. 18-C): the calculation is for that one.
 *
 * Other regimes (and an unknown regime) keep the usual calculation.
 */
final readonly class EmployeeRequirement
{
    public const NOT_APPLICABLE = 'Jornada não se aplica sem empregado.';

    public const DOCUMENT = 'Comprovação de empregado na execução do contrato (registro no eSocial ou no CAGED, ou ficha de registro do empregado): sem empregado, a jornada não se aplica; com empregado, refazer a análise para calcular a repactuação.';

    private function __construct(
        public bool $applies,
        /** Why the workweek is left out (null when it applies). */
        public ?string $reason,
        /** Note to show beside the calculation (the MEI's one employee). */
        public ?string $note,
        /** The information is still missing (null employee answer). */
        public bool $missing,
    ) {}

    public const INCOHERENT = 'Dado incoerente com dedicação exclusiva de mão de obra: confira.';

    /**
     * Lucro presumido / lucro real (or regime not informed): the workweek is
     * calculated anyway, but "no employee" contradicts a contract with
     * dedicated labor. Returns the alert message, or null.
     */
    public static function incoherence(?TaxRegime $regime, ?bool $hasEmployee, bool $dedicatedLabor): ?string
    {
        if ($hasEmployee !== false || ! $dedicatedLabor || in_array($regime, [TaxRegime::Mei, TaxRegime::SimplesNacional], true)) {
            return null;
        }

        return self::INCOHERENT.' O contrato é de serviço com dedicação exclusiva de mão de obra, mas consta que a contratada não possui empregado na execução. A jornada foi calculada mesmo assim (o campo só decide a jornada para MEI e Simples Nacional).';
    }

    public static function check(?TaxRegime $regime, ?bool $hasEmployee): self
    {
        if (! in_array($regime, [TaxRegime::Mei, TaxRegime::SimplesNacional], true)) {
            return new self(true, null, null, false);
        }

        $who = $regime === TaxRegime::Mei ? 'Contratada MEI' : 'Contratada do Simples Nacional';

        if ($hasEmployee === true) {
            return new self(true, null, $regime === TaxRegime::Mei
                ? 'Contratada MEI com empregado na execução: cálculo para 1 empregado, o máximo que o MEI pode contratar (LC 123/2006, art. 18-C).'
                : null, false);
        }

        return $hasEmployee === false
            ? new self(false, self::NOT_APPLICABLE." {$who} sem empregado na execução do contrato: o limite de jornada da EC 141/2026 protege empregados, e não há horas a repactuar.", null, false)
            : new self(false, self::NOT_APPLICABLE." {$who}, e o contrato não informa se há empregado na execução: a jornada só é calculada com empregado.", null, true);
    }
}
