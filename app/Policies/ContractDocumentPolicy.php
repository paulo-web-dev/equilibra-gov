<?php

namespace App\Policies;

use App\Models\ContractDocument;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Documents: every profile reads and downloads; gestor and analista upload and extract. */
class ContractDocumentPolicy
{
    public function viewAny(User $user): Response
    {
        return TenantAccess::read($user);
    }

    public function view(User $user, ContractDocument $document): Response
    {
        return TenantAccess::read($user, $document);
    }

    public function create(User $user): Response
    {
        return TenantAccess::write($user);
    }

    public function extract(User $user, ContractDocument $document): Response
    {
        return TenantAccess::write($user, $document);
    }
}
