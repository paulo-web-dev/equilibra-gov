<?php

namespace App\Services\Platform;

use App\Enums\AuditAction;
use App\Exceptions\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * "Entrar como": the super admin signs in as a user of a client to see what
 * that user sees. The session keeps who the super admin is, a banner says
 * "você está vendo como X", and every change stays blocked (the client's
 * records would carry the client user's name for something the platform
 * did). Start and end are audited in the client's trail.
 */
final class Impersonation
{
    private const KEY = 'impersonator_id';

    public function __construct(private readonly AuditTrail $audit) {}

    public function start(User $admin, User $target): void
    {
        if (! $admin->isSuperAdmin()) {
            throw new BusinessRuleViolation('Só o super administrador pode entrar como outro usuário.', 403);
        }

        if ($target->isSuperAdmin() || $target->tenant_id === null) {
            throw new BusinessRuleViolation('Escolha um usuário de cliente.', 422);
        }

        if (! $target->isActive()) {
            throw new BusinessRuleViolation("{$target->name} não está ativo ({$target->statusLabel()}): não é possível entrar como este usuário.", 422);
        }

        $this->audit->record($target->tenant_id, AuditAction::ImpersonationStarted, $admin,
            "{$admin->name} (super administrador) entrou como {$target->name} ({$target->role->label()}).", $target);

        Auth::guard('web')->login($target);
        session()->regenerate();
        session()->put(self::KEY, $admin->id);
    }

    /** Back to the super admin; null when there was no impersonation. */
    public function stop(): ?User
    {
        $admin = $this->impersonator();
        $target = Auth::guard('web')->user();

        if ($admin === null) {
            return null;
        }

        if ($target instanceof User && $target->tenant_id !== null) {
            $this->audit->record($target->tenant_id, AuditAction::ImpersonationEnded, $admin,
                "{$admin->name} (super administrador) saiu do modo \"entrar como\" {$target->name}.", $target, impersonator: false);
        }

        session()->forget(self::KEY);
        Auth::guard('web')->login($admin);
        session()->regenerate();

        return $admin;
    }

    public function active(): bool
    {
        return app()->bound('session') && request()->hasSession() && session()->has(self::KEY);
    }

    public function impersonator(): ?User
    {
        if (! $this->active()) {
            return null;
        }

        $admin = User::query()->find(session(self::KEY));

        return $admin?->isSuperAdmin() && $admin->isActive() ? $admin : null;
    }
}
