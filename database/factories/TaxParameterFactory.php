<?php

namespace Database\Factories;

use App\Enums\NormativeStatus;
use App\Enums\TaxScenario;
use App\Models\TaxParameter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only — real parameters come from TaxParameterSeeder / the admin.
 *
 * @extends Factory<TaxParameter>
 */
class TaxParameterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'scenario' => TaxScenario::Primary,
            'description' => 'Parâmetro de teste',
            'valid_from' => '2030-01-01',
            'valid_until' => '2030-12-31',
            'cbs_rate' => '8.8000',
            'ibs_rate' => '17.7000',
            'government_purchase_reducer' => '30.0000',
            'iss_icms_factor' => '100.0000',
            'normative_status' => NormativeStatus::InForce,
            'legal_source' => 'Fonte fictícia para testes',
        ];
    }
}
