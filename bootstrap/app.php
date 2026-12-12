<?php

use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureTenantType;
use App\Http\Middleware\SetCurrentTenant;
use App\Support\UploadLimits;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a reverse proxy (production: Apache on the host → container on 127.0.0.1),
        // trust its X-Forwarded-* headers for the client IP (login throttle, audit) and
        // https URLs. TRUSTED_PROXIES: "*" or a comma-separated list; empty = no proxy.
        $proxies = trim((string) env('TRUSTED_PROXIES', ''));
        if ($proxies !== '') {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Web interface: guests go to the login page, signed-in users skip it.
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->isSuperAdmin() ? route('admin.dashboard') : route('dashboard'));

        $middleware->alias([
            'tenant' => SetCurrentTenant::class,
            'super_admin' => EnsureSuperAdmin::class,
            'tenant_type' => EnsureTenantType::class,
        ]);

        // The tenant must be known before route-model binding runs, otherwise
        // bound models would be resolved without the tenant scope.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetCurrentTenant::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API messages are part of the interface: Portuguese, and never leak
        // model class names ("No query results for model [App\Models\...]").
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Recurso não encontrado.'], 404)
            : null);

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Não autenticado.'], 401)
            : null);

        // Upload above post_max_size: a message in Portuguese instead of the bare 413.
        // The session is not started yet (the size check runs first), so the web
        // form gets the message through the query string, not a flash.
        $exceptions->render(fn (PostTooLargeException $e, Request $request) => $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => UploadLimits::tooLargeMessage()], 413)
            : redirect()->route('documents.create', ['erro' => 'tamanho']));

        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Muitas tentativas. Aguarde um instante e tente novamente.'], 429, $e->getHeaders())
            : null);
    })->create();
