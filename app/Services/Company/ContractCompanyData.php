<?php

namespace App\Services\Company;

use App\Exceptions\BusinessRuleViolation;
use App\Models\Contract;
use App\Support\Cnpj;
use InvalidArgumentException;

/**
 * Data the company keeps about each contract it executes (Business module):
 * the contracting public body, the employees allocated and whether the
 * contract's revenue stays in the cumulative PIS/Cofins regime (lucro real,
 * art. 10 da Lei 10.833/2003). The employees also answer "possui empregado"
 * of a reviewed contract (more than zero = yes). Changing what the engine
 * reads asks for a new analysis; nothing is recalculated here.
 */
final class ContractCompanyData
{
    /**
     * @param  array{contracting_party_name?: string|null, contracting_party_cnpj?: string|null, employee_count?: int|string|null, real_profit_cumulative_revenue?: bool|string|null}  $data
     * @return bool whether the engine's inputs changed (the analysis should be redone)
     */
    public function update(Contract $contract, array $data): bool
    {
        $cnpj = trim((string) ($data['contracting_party_cnpj'] ?? ''));

        if ($cnpj !== '' && ! Cnpj::isValid($cnpj)) {
            throw new BusinessRuleViolation('CNPJ do órgão contratante inválido.', 422, ['errors' => ['contracting_party_cnpj' => ['CNPJ inválido.']]]);
        }

        $before = [$contract->has_employee, $contract->real_profit_cumulative_revenue];
        $employees = ($data['employee_count'] ?? '') === '' || ($data['employee_count'] ?? null) === null ? null : (int) $data['employee_count'];
        $cumulative = $data['real_profit_cumulative_revenue'] ?? null;

        // In a draft the contracting party comes from the extraction and is set in the review.
        if (! $contract->isDraft()) {
            $contract->contracting_party_name = blank($data['contracting_party_name'] ?? null) ? null : trim((string) $data['contracting_party_name']);
            $contract->contracting_party_cnpj = $cnpj === '' ? null : $cnpj;
        }
        $contract->employee_count = $employees;
        $contract->real_profit_cumulative_revenue = $cumulative === null || $cumulative === '' ? null : filter_var($cumulative, FILTER_VALIDATE_BOOLEAN);

        if (! $contract->isDraft() && $employees !== null) {
            $contract->has_employee = $employees > 0;
        }

        try {
            $contract->save();
        } catch (InvalidArgumentException $e) {
            throw new BusinessRuleViolation($e->getMessage(), 422);
        }

        return $before !== [$contract->has_employee, $contract->real_profit_cumulative_revenue] && $contract->analyses()->exists();
    }
}
