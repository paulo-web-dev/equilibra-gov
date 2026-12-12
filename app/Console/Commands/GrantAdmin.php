<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Platform\TenantUsers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates (or reactivates) the platform's super admin, a user without
 * tenant, and sends the invitation link; --remover deactivates it.
 * A client's e-mail cannot become the platform's: the profiles are apart.
 */
class GrantAdmin extends Command
{
    protected $signature = 'equilibra:admin {email : E-mail do super administrador} {--nome= : Nome (novo usuário)} {--remover : Desativa o super administrador}';

    protected $description = 'Cria, reativa ou desativa o super administrador da plataforma (clientes, planos e parâmetros globais)';

    public function handle(TenantUsers $users): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && ! $user->isSuperAdmin()) {
            $this->error("{$email} é usuário do cliente #{$user->tenant_id}: o perfil da plataforma usa um e-mail próprio.");

            return self::FAILURE;
        }

        if ($this->option('remover')) {
            if ($user === null) {
                $this->error('Super administrador não encontrado.');

                return self::FAILURE;
            }

            if (User::query()->where('role', UserRole::SuperAdmin->value)->whereNull('deactivated_at')->whereKeyNot($user->id)->doesntExist()) {
                $this->error('Este é o único super administrador ativo: crie outro antes de desativá-lo.');

                return self::FAILURE;
            }

            $user->forceFill(['deactivated_at' => now()])->save();
            $user->tokens()->delete();
            $this->info("{$email}: super administrador desativado.");

            return self::SUCCESS;
        }

        if ($user !== null) {
            $user->forceFill(['deactivated_at' => null])->save();
            $this->info("{$email}: super administrador ativo.");

            return self::SUCCESS;
        }

        $user = new User(['name' => $this->option('nome') ?: 'Super administrador', 'email' => $email, 'password' => Hash::make(Str::random(64))]);
        $user->forceFill(['tenant_id' => null, 'role' => UserRole::SuperAdmin, 'invited_at' => now()])->save();
        $link = $users->sendInvitation($user, null, null);

        $this->info("{$email}: super administrador criado. Convite enviado por e-mail.");
        $this->line("Link para definir a senha (vale 7 dias): {$link}");

        return self::SUCCESS;
    }
}
