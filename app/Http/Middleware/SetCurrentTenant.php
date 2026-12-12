<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the authenticated user's tenant to the request. Must run after
 * authentication and before route-model binding (see bootstrap/app.php).
 *
 * Also cuts off a user deactivated after signing in (session or token), and
 * sends the super admin, who has no tenant, to the platform pages.
 */
final class SetCurrentTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user === null, Response::HTTP_UNAUTHORIZED);

        if (! $user->isActive()) {
            if ($request->is('api/*') || $request->expectsJson()) {
                abort(Response::HTTP_UNAUTHORIZED, 'Usuário desativado.');
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Seu acesso foi desativado. Fale com o gestor do seu órgão.']);
        }

        if ($user->tenant_id === null) {
            if ($user->isSuperAdmin() && ! $request->is('api/*') && ! $request->expectsJson() && $request->isMethod('GET')) {
                return redirect()->route('admin.dashboard');
            }

            abort(Response::HTTP_FORBIDDEN, 'O perfil da plataforma não acessa dados de cliente. Use "Entrar como" no módulo ADM.');
        }

        $this->context->set($user->tenant_id);

        return $next($request);
    }
}
