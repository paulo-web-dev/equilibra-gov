<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform pages (clients, plans, global parameters): active super admin only.
 * While "vendo como" a client user, the session is that user's: 403 here,
 * and the banner offers the way back.
 */
final class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user?->isSuperAdmin() && $user->isActive(), Response::HTTP_FORBIDDEN, 'Acesso restrito ao super administrador da plataforma.');

        return $next($request);
    }
}
