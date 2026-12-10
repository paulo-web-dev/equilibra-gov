<?php

namespace Database\Seeders;

use App\Enums\BrazilianState;
use App\Enums\PublicBodySubtype;
use App\Enums\TenantType;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Cnpj;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Model events stay ON (no WithoutModelEvents): tenancy and validation hooks
 * must run while seeding too.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TaxParameterSeeder::class);

        if (app()->environment('local')) {
            $this->seedDemoTenant();
        }
    }

    /** Fictitious public body for local development. */
    private function seedDemoTenant(): void
    {
        $base = '123456780001';

        $tenant = Tenant::updateOrCreate(
            ['cnpj' => $base.Cnpj::checkDigits($base)],
            [
                'type' => TenantType::PublicBody,
                'subtype' => PublicBodySubtype::CityHall,
                'legal_name' => 'Prefeitura Municipal de Exemplo (demonstração)',
                'city' => 'Exemplo',
                'state' => BrazilianState::SP,
            ],
        );

        $user = User::firstOrNew(['email' => 'demo@equilibra.gov.test']);
        $user->forceFill([
            'tenant_id' => $tenant->id,
            'name' => 'Usuário Demo',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ])->save();
    }
}
