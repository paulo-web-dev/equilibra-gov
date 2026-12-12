<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Platform\TenantUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/** The invitation link: the new user sets the password and goes in. */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $user = $this->pendingUser($request->query('email'), $token);

        return view('web.auth.invitation', [
            'token' => $token,
            'email' => $request->query('email'),
            'invited' => $user,
        ]);
    }

    public function accept(Request $request, TenantUsers $users): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $user = $this->pendingUser($request->input('email'), $request->input('token'));

        if ($user === null) {
            return back()->withErrors(['email' => 'Convite inválido, vencido ou já usado. Peça ao gestor que reenvie o convite.']);
        }

        $users->acceptInvitation($user, $request->input('password'));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->to($user->isSuperAdmin() ? route('admin.dashboard') : route('dashboard'))
            ->with('status', 'Senha definida. Bem-vindo(a) ao Equilibra.gov!');
    }

    /** The invited user, when the token is valid and the invitation still open. */
    private function pendingUser(?string $email, string $token): ?User
    {
        if ($email === null) {
            return null;
        }

        $user = User::query()->where('email', Str::lower(trim($email)))->first();

        if ($user === null || ! $user->isPendingInvitation() || $user->isDeactivated()) {
            return null;
        }

        return Password::broker('invitations')->tokenExists($user, $token) ? $user : null;
    }
}
