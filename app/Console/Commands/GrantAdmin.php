<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;

/** Grants (or removes, with --remover) the admin profile, which edits the global parameters. */
class GrantAdmin extends Command
{
    protected $signature = 'equilibra:admin {email : E-mail do usuário} {--remover : Volta o usuário ao perfil comum}';

    protected $description = 'Concede ou remove o perfil administrador (edição dos parâmetros tributários e municipais)';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('Usuário não encontrado.');

            return self::FAILURE;
        }

        $role = $this->option('remover') ? UserRole::User : UserRole::Admin;
        $user->forceFill(['role' => $role])->save();

        $this->info("{$user->email}: perfil {$role->label()}.");

        return self::SUCCESS;
    }
}
