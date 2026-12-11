<?php

namespace Database\Factories;

use App\Enums\BrazilianState;
use App\Enums\TaxRegime;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tenant comes from the TenantContext (or an explicit tenant_id), like any
 * business model.
 *
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cnpj' => TenantFactory::fakeCnpj(),
            'legal_name' => fake()->company().' Ltda.',
            'trade_name' => null,
            'tax_regime' => TaxRegime::PresumedProfit,
            'opts_regular_ibs_cbs' => null,
            'city' => fake()->city(),
            'state' => fake()->randomElement(BrazilianState::cases()),
        ];
    }

    public function regime(?TaxRegime $regime, ?bool $optsRegularIbsCbs = null): static
    {
        return $this->state(fn () => [
            'tax_regime' => $regime,
            'opts_regular_ibs_cbs' => $optsRegularIbsCbs,
        ]);
    }
}
