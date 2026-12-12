<?php

namespace App\Http\Controllers\Web;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Platform\AuditTrail;
use App\Services\Platform\TenantUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * "Esqueci a senha". The answer is the same whether or not the e-mail exists.
 * A user whose invitation is still pending gets the invitation again (the
 * link that sets the first password); a deactivated user gets nothing.
 */
class PasswordController extends Controller
{
    /** Same message for any e-mail: does not reveal who has access. */
    public const SENT = 'Se o e-mail estiver cadastrado e ativo, você vai receber um link para definir a senha em instantes.';

    public function request(): View
    {
        return view('web.auth.forgot-password');
    }

    public function email(Request $request, TenantUsers $users): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        $user = User::query()->where('email', Str::lower(trim($request->input('email'))))->first();

        if ($user !== null && ! $user->isDeactivated()) {
            if ($user->isPendingInvitation()) {
                $users->sendInvitation($user, $user->tenant, null);
            } else {
                Password::broker('users')->sendResetLink(['email' => $user->email]);
            }
        }

        return back()->with('status', self::SENT);
    }

    public function edit(Request $request, string $token): View
    {
        return view('web.auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request, AuditTrail $audit): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker('users')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($audit) {
                if ($user->isDeactivated()) {
                    return;
                }

                $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();

                if ($user->tenant_id !== null) {
                    $audit->record($user->tenant_id, AuditAction::PasswordReset, $user, "{$user->name} redefiniu a senha pelo link de \"esqueci a senha\".", $user);
                }
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Link inválido ou vencido. Peça um novo em "Esqueci a senha".']);
        }

        return redirect()->route('login')->with('status', 'Senha redefinida. Entre com a nova senha.');
    }
}
