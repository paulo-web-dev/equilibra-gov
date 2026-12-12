<?php

namespace App\Http\Controllers\Web;

use App\Enums\TaxRegime;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Services\Company\CompanyProfile;
use App\Services\Contracts\StaleAnalyses;
use App\Services\Platform\PlanUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Minha empresa" (Business module, manager): registration and Receita
 * Federal data (CNAE, Simples/MEI, ECF), the regime the company informs,
 * plan, limits, use and history.
 */
class CompanyController extends Controller
{
    public function show(Request $request, PlanUsage $usage, CompanyProfile $profile, StaleAnalyses $stale): View
    {
        $tenant = $this->tenant($request);
        Gate::authorize('view', $tenant);

        return view('web.company.show', [
            'tenant' => $tenant,
            'usage' => $usage->for($tenant),
            'suggestion' => $profile->suggestion($tenant),
            'regimes' => TaxRegime::cases(),
            'stale' => $stale->list(),
            'history' => AuditLog::query()->with(['user', 'impersonator'])->latest('id')->limit(30)->get(),
        ]);
    }

    public function regime(Request $request, CompanyProfile $profile): RedirectResponse
    {
        $tenant = $this->tenant($request);
        Gate::authorize('updateProfile', $tenant);
        $data = $request->validate(['tax_regime' => ['nullable', Rule::enum(TaxRegime::class)]]);

        $profile->updateRegime($tenant, TaxRegime::tryFrom((string) ($data['tax_regime'] ?? '')), $request->user());

        return redirect()->route('company.show')->with('status', 'Regime tributário salvo.');
    }

    /** "Refazer análise" of every contract whose analysis predates a change of regime or revenue. */
    public function reanalyze(Request $request, StaleAnalyses $stale): RedirectResponse
    {
        Gate::authorize('updateProfile', $this->tenant($request));
        ['done' => $done, 'refused' => $refused] = $stale->rerun($request->user());

        $redirect = redirect()->route('company.show');

        if ($done !== []) {
            $redirect->with('status', count($done) === 1
                ? "Análise refeita: contrato {$done[0]}."
                : 'Análises refeitas: contratos '.implode(', ', $done).'.');
        }

        return $refused === [] ? $redirect : $redirect->with('refused', $refused);
    }

    public function refresh(Request $request, CompanyProfile $profile): RedirectResponse
    {
        $tenant = $this->tenant($request);
        Gate::authorize('updateProfile', $tenant);

        try {
            $profile->refresh($tenant, $request->user(), fresh: true);
        } catch (BusinessRuleViolation $e) {
            return redirect()->route('company.show')->with('error', $e->getMessage());
        }

        return redirect()->route('company.show')->with('status', 'Dados da Receita Federal atualizados.');
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::query()->findOrFail($request->user()->tenant_id);
    }
}
