<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Users of a client: managed by its managers (the platform manages clients in the ADM module). */
class UserPolicy
{
    public function viewAny(User $user): Response
    {
        return TenantAccess::manage($user);
    }

    public function create(User $user): Response
    {
        return TenantAccess::manage($user, writing: true);
    }

    public function update(User $user, User $member): Response
    {
        $manage = TenantAccess::manage($user, writing: true);

        if ($manage->denied()) {
            return $manage;
        }

        return $member->tenant_id === $user->tenant_id ? Response::allow() : Response::denyAsNotFound('Recurso não encontrado.');
    }
}
