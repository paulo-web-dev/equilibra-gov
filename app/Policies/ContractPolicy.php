<?php

namespace App\Policies;

use App\Models\Contract;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Contracts: every profile of the client reads; gestor and analista change. */
class ContractPolicy
{
    public function viewAny(User $user): Response
    {
        return TenantAccess::read($user);
    }

    public function view(User $user, Contract $contract): Response
    {
        return TenantAccess::read($user, $contract);
    }

    public function create(User $user): Response
    {
        return TenantAccess::write($user);
    }

    public function update(User $user, Contract $contract): Response
    {
        return TenantAccess::write($user, $contract);
    }

    public function delete(User $user, Contract $contract): Response
    {
        return TenantAccess::write($user, $contract);
    }

    /** Field review and "marcar como conferido". */
    public function review(User $user, Contract $contract): Response
    {
        return TenantAccess::write($user, $contract);
    }

    public function analyze(User $user, Contract $contract): Response
    {
        return TenantAccess::write($user, $contract);
    }

    public function enrich(User $user, Contract $contract): Response
    {
        return TenantAccess::write($user, $contract);
    }

    /** Business module: the company's request or reply for this contract (write). */
    public function claim(User $user, Contract $contract): Response
    {
        $access = TenantAccess::write($user, $contract);

        if ($access->denied()) {
            return $access;
        }

        return $user->tenant?->isCompany() ? Response::allow() : Response::denyAsNotFound();
    }
}
