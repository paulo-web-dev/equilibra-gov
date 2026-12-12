<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * Demo super admin of the platform (no tenant): clients, plans, global
 * parameters, "entrar como". Local and demo seeds only; in production the
 * super admin is created with "php artisan equilibra:admin {email}".
 */
class PlatformAdminSeeder extends Seeder
{
    public const EMAIL = 'superadmin@equilibra.gov.test';

    public function run(): void
    {
        $user = User::firstOrNew(['email' => self::EMAIL]);

        if ($user->exists && $user->tenant_id !== null) {
            throw new InvalidArgumentException('O e-mail '.self::EMAIL.' já pertence a um cliente.');
        }

        $user->forceFill([
            'tenant_id' => null,
            'role' => UserRole::SuperAdmin,
            'name' => 'Super Administrador (demonstração)',
            'password' => Hash::make(DemoPassword::value()),
            'email_verified_at' => now(),
            'invitation_accepted_at' => $user->invitation_accepted_at ?? now(),
            'deactivated_at' => null,
            'onboarded_at' => now(),
        ])->save();
    }
}
