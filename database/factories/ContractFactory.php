<?php

namespace Database\Factories;

use App\Enums\ContractCategory;
use App\Models\Contract;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tenant comes from the TenantContext (or an explicit tenant_id); the
 * supplier is created in that same tenant.
 *
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => fn (array $attributes) => Supplier::factory()->state(
                isset($attributes['tenant_id']) ? ['tenant_id' => $attributes['tenant_id']] : [],
            ),
            'number' => fake()->unique()->numerify('###/2026'),
            'procurement_process' => fake()->numerify('PA ####/2026'),
            'pncp_control_number' => null,
            'object' => 'Prestação de serviços de '.fake()->words(3, true),
            'category' => ContractCategory::Service,
            'total_value' => '120000.00',
            'monthly_value' => '10000.00',
            'signed_on' => '2026-03-01',
            'starts_on' => '2026-03-01',
            'ends_on' => '2027-02-28',
        ];
    }

    public function dedicatedLabor(): static
    {
        return $this->state(fn () => ['category' => ContractCategory::DedicatedLaborService]);
    }
}
