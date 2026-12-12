<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\Impersonation;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * The rules every policy of client data shares:
 * - read: an active user of the client (the super admin only through "entrar como");
 * - write: read + a profile that changes data (gestor, analista) + subscription
 *   neither suspended nor expired + not "vendo como" (the platform only looks).
 * Records of another client are also refused here (they are already
 * invisible through the tenant scope: defense in depth).
 */
final class TenantAccess
{
    public static function read(User $user, ?Model $record = null): Response
    {
        if ($user->tenant_id === null) {
            return Response::deny('O perfil da plataforma não acessa dados de cliente. Use "Entrar como" no módulo ADM.');
        }

        if (! $user->isActive()) {
            return Response::deny('Usuário desativado.');
        }

        if ($record !== null && (int) $record->getAttribute('tenant_id') !== $user->tenant_id) {
            return Response::denyAsNotFound('Recurso não encontrado.');
        }

        return Response::allow();
    }

    public static function write(User $user, ?Model $record = null): Response
    {
        $read = self::read($user, $record);

        if ($read->denied()) {
            return $read;
        }

        if (app(Impersonation::class)->active()) {
            return Response::deny('Modo "entrar como": você está só visualizando. Alterações ficam bloqueadas para não serem registradas em nome do usuário do cliente.');
        }

        if (! $user->role->writesTenantData()) {
            return Response::deny("Seu perfil ({$user->role->label()}) só consulta. Peça ao gestor do órgão um perfil de analista para enviar, conferir ou analisar.");
        }

        $tenant = $user->relationLoaded('tenant') ? $user->tenant : Tenant::query()->find($user->tenant_id);

        if ($message = $tenant?->readOnlyMessage()) {
            return Response::deny($message);
        }

        return Response::allow();
    }

    /** User administration and "Meu órgão": the client's managers. */
    public static function manage(User $user, bool $writing = false): Response
    {
        $base = $writing ? self::write($user) : self::read($user);

        if ($base->denied()) {
            return $base;
        }

        return $user->isManager()
            ? Response::allow()
            : Response::deny($user->tenant?->isCompany() ? 'Acesso restrito ao gestor da empresa.' : 'Acesso restrito ao gestor do órgão.');
    }
}
