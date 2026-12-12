<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Platform\Impersonation;
use Illuminate\Http\RedirectResponse;

class ImpersonationController extends Controller
{
    public function stop(Impersonation $impersonation): RedirectResponse
    {
        $tenantId = auth()->user()?->tenant_id;
        $admin = $impersonation->stop();

        if ($admin === null) {
            return redirect()->route('dashboard');
        }

        return redirect()->to($tenantId ? route('admin.tenants.show', $tenantId) : route('admin.dashboard'))
            ->with('status', 'Você saiu do modo "entrar como".');
    }
}
