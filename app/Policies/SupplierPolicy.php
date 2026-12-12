<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SupplierPolicy
{
    public function viewAny(User $user): Response
    {
        return TenantAccess::read($user);
    }

    public function view(User $user, Supplier $supplier): Response
    {
        return TenantAccess::read($user, $supplier);
    }

    public function create(User $user): Response
    {
        return TenantAccess::write($user);
    }

    public function update(User $user, Supplier $supplier): Response
    {
        return TenantAccess::write($user, $supplier);
    }

    public function delete(User $user, Supplier $supplier): Response
    {
        return TenantAccess::write($user, $supplier);
    }
}
