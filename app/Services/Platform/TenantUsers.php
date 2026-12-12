<?php

namespace App\Services\Platform;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Users of a client: invitation (the user sets the password through a link),
 * profile, deactivation and reactivation. Every rule lives here, so the
 * manager's screen, the super admin's screen and any future endpoint behave
 * the same. Each change is audited.
 */
final class TenantUsers
{
    public function __construct(
        private readonly PlanUsage $usage,
        private readonly AuditTrail $audit,
    ) {}

    /** Creates the user with an unusable password and sends the invitation. */
    public function invite(Tenant $tenant, string $name, string $email, UserRole $role, ?User $by): User
    {
        if (! in_array($role, UserRole::tenantRoles(), true)) {
            throw new BusinessRuleViolation('Perfil inválido para usuário de cliente.', 422);
        }

        $email = Str::lower(trim($email));

        if (User::query()->where('email', $email)->exists()) {
            throw new BusinessRuleViolation('Este e-mail já tem acesso ao Equilibra.gov. Use outro e-mail.', 422, ['errors' => ['email' => ['Este e-mail já tem acesso ao Equilibra.gov.']]]);
        }

        $this->usage->ensureCanAddUser($tenant);

        $user = DB::transaction(function () use ($tenant, $name, $email, $role, $by) {
            $user = new User(['name' => trim($name), 'email' => $email, 'password' => Hash::make(Str::random(64))]);
            $user->forceFill([
                'tenant_id' => $tenant->id,
                'role' => $role,
                'invited_at' => now(),
                'invited_by' => $by?->id,
            ])->save();

            $this->audit->record($tenant, AuditAction::UserInvited, $by, "Convite enviado a {$user->name} <{$user->email}> com o perfil {$role->label()}.", $user,
                ['role' => ['from' => null, 'to' => $role->value]]);

            return $user;
        });

        $this->sendInvitation($user, $tenant, $by);

        return $user;
    }

    public function resendInvitation(User $user, ?User $by): void
    {
        if (! $user->isPendingInvitation()) {
            throw new BusinessRuleViolation("{$user->name} já aceitou o convite.", 422);
        }

        if ($user->isDeactivated()) {
            throw new BusinessRuleViolation("{$user->name} está desativado: reative antes de reenviar o convite.", 422);
        }

        $tenant = $user->tenant;

        if ($tenant !== null) {
            $this->usage->ensureWritable($tenant);
            $this->audit->record($tenant, AuditAction::InvitationResent, $by, "Convite reenviado a {$user->name} <{$user->email}>.", $user);
        }

        $user->forceFill(['invited_at' => now()])->save();
        $this->sendInvitation($user, $tenant, $by);
    }

    public function changeRole(User $user, UserRole $role, User $by): void
    {
        $this->assertManageable($user, $by, 'alterar o próprio perfil');

        if (! in_array($role, UserRole::tenantRoles(), true)) {
            throw new BusinessRuleViolation('Perfil inválido para usuário de cliente.', 422);
        }

        if ($user->role === $role) {
            return;
        }

        if ($user->role === UserRole::Manager) {
            $this->assertAnotherManager($user);
        }

        $from = $user->role;
        $user->forceFill(['role' => $role])->save();

        $this->audit->record($user->tenant_id, AuditAction::RoleChanged, $by, "Perfil de {$user->name}: {$from->label()} → {$role->label()}.", $user,
            ['role' => ['from' => $from->value, 'to' => $role->value]]);
    }

    public function deactivate(User $user, User $by): void
    {
        $this->assertManageable($user, $by, 'desativar a si mesmo');

        if ($user->isDeactivated()) {
            return;
        }

        if ($user->role === UserRole::Manager) {
            $this->assertAnotherManager($user);
        }

        DB::transaction(function () use ($user, $by) {
            $user->forceFill(['deactivated_at' => now(), 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete(); // API tokens stop at once; the session is cut by the tenant middleware
            Password::broker('invitations')->deleteToken($user);

            $this->audit->record($user->tenant_id, AuditAction::UserDeactivated, $by, "{$user->name} <{$user->email}> desativado.", $user);
        });
    }

    public function reactivate(User $user, User $by): void
    {
        $this->assertManageable($user, $by, 'reativar a si mesmo');

        if (! $user->isDeactivated()) {
            return;
        }

        $this->usage->ensureCanAddUser($user->tenant);

        $user->forceFill(['deactivated_at' => null])->save();
        $this->audit->record($user->tenant_id, AuditAction::UserReactivated, $by, "{$user->name} <{$user->email}> reativado.", $user);
    }

    /** Sets the password from the invitation link. */
    public function acceptInvitation(User $user, string $password): void
    {
        $user->forceFill([
            'password' => Hash::make($password),
            'invitation_accepted_at' => now(),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'remember_token' => Str::random(60),
        ])->save();

        Password::broker('invitations')->deleteToken($user);

        if ($user->tenant_id !== null) {
            $this->audit->record($user->tenant_id, AuditAction::InvitationAccepted, $user, "{$user->name} aceitou o convite e definiu a senha.", $user);
        }
    }

    /** New token (the previous link stops working) and the e-mail; returns the link. */
    public function sendInvitation(User $user, ?Tenant $tenant, ?User $by): string
    {
        $token = Password::broker('invitations')->createToken($user);
        $days = intdiv((int) config('auth.passwords.invitations.expire'), 60 * 24);
        $notification = new UserInvitation($token, $tenant?->legal_name ?? 'Plataforma Equilibra.gov', $by?->name, max(1, $days));

        $user->notify($notification);

        return $notification->url($user);
    }

    private function assertManageable(User $user, User $by, string $selfAction): void
    {
        if ($user->tenant_id === null) {
            throw new BusinessRuleViolation('Usuário da plataforma não é administrado pelo cliente.', 403);
        }

        if ($user->is($by)) {
            throw new BusinessRuleViolation("Você não pode {$selfAction}. Peça a outro gestor do órgão.", 422);
        }

        $this->usage->ensureWritable($user->tenant);
    }

    /** A client never stays without an active manager. */
    private function assertAnotherManager(User $user): void
    {
        $others = User::query()->where('tenant_id', $user->tenant_id)->where('role', UserRole::Manager->value)
            ->whereKeyNot($user->id)->active()->exists();

        if (! $others) {
            throw new BusinessRuleViolation('O órgão precisa de pelo menos um gestor ativo. Promova outro usuário a gestor antes.', 422);
        }
    }
}
