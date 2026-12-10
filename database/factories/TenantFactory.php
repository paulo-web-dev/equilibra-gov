<?php

namespace Database\Factories;

use App\Enums\BrazilianState;
use App\Enums\PublicBodySubtype;
use App\Enums\TenantType;
use App\Models\Tenant;
use App\Support\Cnpj;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        $city = fake()->city();

        return [
            'type' => TenantType::PublicBody,
            'subtype' => PublicBodySubtype::CityHall,
            'legal_name' => "Prefeitura Municipal de {$city}",
            'cnpj' => self::fakeCnpj(),
            'city' => $city,
            'ibge_city_code' => fake()->numerify('#######'),
            'state' => fake()->randomElement(BrazilianState::cases()),
        ];
    }

    public function publicBody(PublicBodySubtype $subtype = PublicBodySubtype::CityHall): static
    {
        return $this->state(fn () => [
            'type' => TenantType::PublicBody,
            'subtype' => $subtype,
        ]);
    }

    public function company(): static
    {
        return $this->state(fn () => [
            'type' => TenantType::Company,
            'subtype' => null,
            'legal_name' => fake()->company().' Ltda.',
        ]);
    }

    /** Random CNPJ with valid check digits (numeric, branch 0001). */
    public static function fakeCnpj(): string
    {
        $base = fake()->unique()->numerify('########').'0001';

        return $base.Cnpj::checkDigits($base);
    }
}
