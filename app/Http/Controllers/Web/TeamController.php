<?php

namespace App\Http\Controllers\Web;

use App\Enums\UserRole;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\PlanUsage;
use App\Services\Platform\TenantUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Usuários": the client's manager invites, changes profiles, deactivates and reactivates. */
class TeamController extends Controller
{
    public function index(Request $request, PlanUsage $usage): View
    {
        Gate::authorize('viewAny', User::class);
        $tenant = $this->tenant($request);

        return view('web.team.index', [
            'tenant' => $tenant,
            'members' => $tenant->users()->with('inviter')->orderByRaw('deactivated_at is not null')->orderBy('name')->get(),
            'roles' => UserRole::tenantRoles(),
            'seats' => $usage->seatsTaken($tenant),
            'limitMessage' => $usage->userLimitMessage($tenant),
            'canManage' => Gate::allows('create', User::class),
            'denial' => Gate::inspect('create', User::class)->message(),
            'history' => AuditLog::query()->with(['user', 'impersonator'])
                ->whereIn('action', ['convite_enviado', 'convite_reenviado', 'convite_aceito', 'perfil_alterado', 'usuario_desativado', 'usuario_reativado', 'senha_redefinida'])
                ->latest('id')->limit(20)->get(),
        ]);
    }

    public function invite(Request $request, TenantUsers $users): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(array_map(fn (UserRole $r) => $r->value, UserRole::tenantRoles()))],
        ]);

        try {
            $user = $users->invite($this->tenant($request), $data['name'], $data['email'], UserRole::from($data['role']), $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', "Convite enviado para {$user->email}. O link para definir a senha vale por 7 dias.");
    }

    public function role(Request $request, int $member, TenantUsers $users): RedirectResponse
    {
        $user = $this->member($request, $member);
        $data = $request->validate(['role' => ['required', Rule::in(array_map(fn (UserRole $r) => $r->value, UserRole::tenantRoles()))]]);

        return $this->run(fn () => $users->changeRole($user, UserRole::from($data['role']), $request->user()), "Perfil de {$user->name} alterado.");
    }

    public function deactivate(Request $request, int $member, TenantUsers $users): RedirectResponse
    {
        $user = $this->member($request, $member);

        return $this->run(fn () => $users->deactivate($user, $request->user()), "{$user->name} desativado. O acesso foi encerrado.");
    }

    public function reactivate(Request $request, int $member, TenantUsers $users): RedirectResponse
    {
        $user = $this->member($request, $member);

        return $this->run(fn () => $users->reactivate($user, $request->user()), "{$user->name} reativado.");
    }

    public function resend(Request $request, int $member, TenantUsers $users): RedirectResponse
    {
        $user = $this->member($request, $member);

        return $this->run(fn () => $users->resendInvitation($user, $request->user()), "Convite reenviado para {$user->email}.");
    }

    private function run(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $message);
    }

    /** Only users of the current client: another client's id is a 404. */
    private function member(Request $request, int $id): User
    {
        $user = $this->tenant($request)->users()->findOrFail($id);
        Gate::authorize('update', $user);

        return $user;
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::query()->findOrFail($request->user()->tenant_id);
    }
}
