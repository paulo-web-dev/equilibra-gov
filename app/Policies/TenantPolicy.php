<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** "Meu órgão" (the client's own data, plan and use): its managers. Clients themselves: the super admin. */
class TenantPolicy
{
    public function view(User $user, Tenant $tenant): Response
    {
        if ($user->isSuperAdmin()) {
            return $user->isActive() ? Response::allow() : Response::deny('Usuário desativado.');
        }

        $manage = TenantAccess::manage($user);

        if ($manage->denied()) {
            return $manage;
        }

        return $tenant->id === $user->tenant_id ? Response::allow() : Response::denyAsNotFound('Recurso não encontrado.');
    }

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() && $user->isActive();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $this->viewAny($user);
    }

    /** Business module: the company's managers keep its tax profile (regime, Receita data). */
    public function updateProfile(User $user, Tenant $tenant): Response
    {
        $manage = TenantAccess::manage($user, writing: true);

        if ($manage->denied()) {
            return $manage;
        }

        return $tenant->id === $user->tenant_id && $tenant->isCompany() ? Response::allow() : Response::denyAsNotFound('Recurso não encontrado.');
    }
}
