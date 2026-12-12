<?php

namespace App\Http\Middleware;

use App\Enums\TenantType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Screens of one kind of client only (tenant_type:empresa — Business module;
 * tenant_type:orgao_publico — the public body's). The other kind gets a 404:
 * the page does not exist for it. Runs after the tenant middleware.
 */
class EnsureTenantType
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        abort_unless($request->user()?->tenant?->type === TenantType::from($type), 404);

        return $next($request);
    }
}
