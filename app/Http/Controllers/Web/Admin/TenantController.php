<?php

namespace App\Http\Controllers\Web\Admin;

use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Enrichment\Exceptions\CompanyNotFound;
use App\Domain\Enrichment\Exceptions\RegistryUnavailable;
use App\Enums\BrazilianState;
use App\Enums\GovernmentSphere;
use App\Enums\PublicBodySubtype;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantType;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TenantRequest;
use App\Models\AuditLog;
use App\Models\Municipality;
use App\Models\Tenant;
use App\Services\Platform\Impersonation;
use App\Services\Platform\PlanUsage;
use App\Services\Platform\TenantProvisioning;
use App\Services\Platform\TenantUsers;
use App\Support\Cnpj;
use App\Tenancy\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** ADM module: clients (registration, plan, limits, subscription, first manager, "entrar como"). */
class TenantController extends Controller
{
    public function index(Request $request, PlanUsage $usage): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('situacao');
        $type = $request->query('tipo');
        $plan = $request->query('plano');

        $tenants = Tenant::query()
            ->when($q !== '', function ($query) use ($q) {
                $digits = preg_replace('/[^0-9A-Za-z]/', '', $q);
                $query->where(fn ($w) => $w->where('legal_name', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")
                    ->when($digits !== '', fn ($w) => $w->orWhere('cnpj', 'like', '%'.strtoupper($digits).'%')));
            })
            ->when(TenantType::tryFrom((string) $type), fn ($query, $t) => $query->where('type', $t->value))
            ->when(SubscriptionPlan::tryFrom((string) $plan), fn ($query, $p) => $query->where('plan', $p->value))
            ->orderBy('legal_name')
            ->get();

        // Situation is effective (an expired date turns active into "vencido"): filtered after reading.
        if ($filter = SubscriptionStatus::tryFrom((string) $status)) {
            $tenants = $tenants->filter(fn (Tenant $t) => $t->subscriptionStatus() === $filter)->values();
        }

        return view('web.admin.tenants.index', [
            'tenants' => $tenants,
            'usage' => $usage->forTenants($tenants),
            'filters' => ['q' => $q, 'situacao' => $status, 'tipo' => $type, 'plano' => $plan],
        ]);
    }

    /** ?cnpj= fills the form from the Receita Federal (BrasilAPI). */
    public function create(Request $request, CompanyRegistry $registry): View
    {
        $tenant = new Tenant(['type' => TenantType::PublicBody, 'sphere' => GovernmentSphere::Municipal]);
        $tenant->forceFill(['subscription_status' => SubscriptionStatus::Trial, 'subscription_starts_on' => Carbon::today()]);
        $lookup = null;

        if ($request->filled('cnpj')) {
            $lookup = $this->lookup((string) $request->query('cnpj'), $registry, $tenant);
        }

        return $this->form($tenant, $lookup);
    }

    public function store(TenantRequest $request, TenantProvisioning $provisioning): RedirectResponse
    {
        try {
            $tenant = $provisioning->create($request->validated(), $request->input('manager_name'), $request->input('manager_email'), $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors($e->errors() ?: ['tenant' => $e->getMessage()]);
        }

        return redirect()->route('admin.tenants.show', $tenant)
            ->with('status', "Cliente cadastrado. Convite enviado ao gestor ({$request->input('manager_email')}).");
    }

    public function show(Tenant $tenant, PlanUsage $usage): View
    {
        return view('web.admin.tenants.show', [
            'tenant' => $tenant,
            'usage' => $usage->for($tenant),
            'members' => $tenant->users()->orderByRaw('deactivated_at is not null')->orderBy('name')->get(),
            'history' => AuditLog::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)
                ->with(['user', 'impersonator'])->latest('id')->limit(50)->get(),
        ]);
    }

    public function edit(Tenant $tenant): View
    {
        return $this->form($tenant);
    }

    public function update(TenantRequest $request, Tenant $tenant, TenantProvisioning $provisioning): RedirectResponse
    {
        try {
            $provisioning->update($tenant, $request->validated(), $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors($e->errors() ?: ['tenant' => $e->getMessage()]);
        }

        return redirect()->route('admin.tenants.show', $tenant)->with('status', 'Cliente atualizado.');
    }

    /** Signs in as a user of the client (default: its first active manager), read only. */
    public function impersonate(Request $request, Tenant $tenant, Impersonation $impersonation): RedirectResponse
    {
        $users = $tenant->users();
        $target = $request->filled('user_id')
            ? $users->find($request->integer('user_id'))
            : $tenant->users()->where('role', UserRole::Manager->value)->active()->orderBy('id')->first();

        if ($target === null) {
            return back()->with('error', 'O cliente não tem um usuário ativo para entrar como (o convite do gestor pode estar pendente).');
        }

        try {
            $impersonation->start($request->user(), $target);
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('dashboard')->with('status', "Você está vendo como {$target->name} ({$tenant->legal_name}). Alterações ficam bloqueadas neste modo.");
    }

    public function resend(Request $request, Tenant $tenant, int $member, TenantUsers $users): RedirectResponse
    {
        $user = $tenant->users()->findOrFail($member);

        try {
            $users->resendInvitation($user, $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Convite reenviado para {$user->email}.");
    }

    /** @return array{ok: bool, message: string} */
    private function lookup(string $cnpj, CompanyRegistry $registry, Tenant $tenant): array
    {
        if (! Cnpj::isValid($cnpj)) {
            return ['ok' => false, 'message' => 'CNPJ inválido: confira os dígitos.'];
        }

        $tenant->cnpj = $cnpj;

        if (Tenant::query()->where('cnpj', Cnpj::normalize($cnpj))->exists()) {
            return ['ok' => false, 'message' => 'Este CNPJ já é de um cliente cadastrado.'];
        }

        try {
            $company = $registry->find($cnpj);
        } catch (CompanyNotFound) {
            return ['ok' => false, 'message' => 'CNPJ não encontrado na Receita Federal. Preencha os dados à mão.'];
        } catch (RegistryUnavailable) {
            return ['ok' => false, 'message' => 'Receita Federal indisponível agora (BrasilAPI). Preencha os dados à mão ou tente de novo.'];
        }

        // As registered (the Receita writes without accents, in capitals): the super admin may adjust it.
        $tenant->legal_name = $company->legalName;
        $state = $company->state !== null ? BrazilianState::tryFrom(strtoupper($company->state)) : null;
        $municipality = $company->ibgeCityCode !== null ? Municipality::query()->find($company->ibgeCityCode) : null;
        $municipality ??= $company->city !== null && $state !== null ? Municipality::matching($company->city, $state->value)->first() : null;

        $tenant->city = $municipality?->name ?? $company->city;
        $tenant->state = $state;
        $tenant->subtype = self::guessSubtype($company->legalName);

        return ['ok' => true, 'message' => "Dados preenchidos pela {$company->source} (consulta em ".Carbon::parse($company->consultedAt)->format('d/m/Y').'). Confira antes de salvar.'];
    }

    /** From the legal name ("CAMARA MUNICIPAL DE ...", "MUNICIPIO DE ..."); the super admin confirms. */
    private static function guessSubtype(?string $legalName): ?PublicBodySubtype
    {
        $name = mb_strtoupper((string) $legalName);

        return match (true) {
            str_contains($name, 'CAMARA') || str_contains($name, 'CÂMARA') => PublicBodySubtype::CityCouncil,
            str_starts_with($name, 'MUNICIPIO') || str_starts_with($name, 'MUNICÍPIO') || str_contains($name, 'PREFEITURA') => PublicBodySubtype::CityHall,
            str_contains($name, 'CONSORCIO') || str_contains($name, 'CONSÓRCIO') => PublicBodySubtype::Consortium,
            str_contains($name, 'PREVIDENCIA') || str_contains($name, 'PREVIDÊNCIA') => PublicBodySubtype::PensionInstitute,
            str_contains($name, 'FUNDO') => PublicBodySubtype::Fund,
            str_contains($name, 'AUTARQUIA') || str_contains($name, 'SERVICO AUTONOMO') || str_contains($name, 'SERVIÇO AUTÔNOMO') => PublicBodySubtype::Autarchy,
            default => null,
        };
    }

    /** @param array{ok: bool, message: string}|null $lookup */
    private function form(Tenant $tenant, ?array $lookup = null): View
    {
        return view('web.admin.tenants.form', [
            'tenant' => $tenant,
            'lookup' => $lookup,
            'types' => TenantType::cases(),
            'subtypes' => PublicBodySubtype::cases(),
            'spheres' => GovernmentSphere::cases(),
            'states' => BrazilianState::cases(),
            'plans' => SubscriptionPlan::cases(),
            'statuses' => SubscriptionStatus::cases(),
        ]);
    }
}
