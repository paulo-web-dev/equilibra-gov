<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Services\Platform\PlanUsage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** "Meu órgão": the client's registration, plan, limits, use and subscription (read only: the platform edits). */
class OrganizationController extends Controller
{
    public function __invoke(Request $request, PlanUsage $usage): View
    {
        $tenant = Tenant::query()->findOrFail($request->user()->tenant_id);
        Gate::authorize('view', $tenant);

        return view('web.organization', [
            'tenant' => $tenant,
            'usage' => $usage->for($tenant),
            'history' => AuditLog::query()->with(['user', 'impersonator'])->latest('id')->limit(30)->get(),
        ]);
    }
}
