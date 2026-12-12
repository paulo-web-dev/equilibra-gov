<?php

namespace App\Services\Platform;

use App\Enums\AuditAction;
use App\Enums\BrazilianState;
use App\Enums\GovernmentSphere;
use App\Enums\PublicBodySubtype;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantType;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Municipality;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Cnpj;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Registration of clients by the super admin: data, plan, limits and
 * subscription, and the client's first manager (invited by e-mail).
 * Changes are audited in the client's trail: registration data and plan
 * separately.
 */
final class TenantProvisioning
{
    /** Registration data (cliente_alterado). */
    public const REGISTRATION_FIELDS = ['type', 'subtype', 'sphere', 'legal_name', 'cnpj', 'city', 'state', 'ibge_city_code', 'population'];

    /** Plan, limits and subscription (plano_alterado). */
    public const PLAN_FIELDS = ['plan', 'max_users', 'max_analyses_per_year', 'max_contracts', 'subscription_starts_on', 'subscription_ends_on', 'subscription_status'];

    public function __construct(
        private readonly TenantUsers $users,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated form data (see TenantRequest)
     */
    public function create(array $data, string $managerName, string $managerEmail, User $admin): Tenant
    {
        if (User::query()->where('email', mb_strtolower(trim($managerEmail)))->exists()) {
            throw new BusinessRuleViolation('O e-mail do gestor já tem acesso ao Equilibra.gov. Use outro e-mail.', 422, ['errors' => ['manager_email' => ['Este e-mail já tem acesso ao Equilibra.gov.']]]);
        }

        $values = $this->values($data);

        $tenant = DB::transaction(function () use ($values, $managerName, $managerEmail, $admin) {
            $tenant = new Tenant;
            $this->fill($tenant, $values);

            $this->audit->record($tenant, AuditAction::TenantCreated, $admin, "Cliente cadastrado: {$tenant->legal_name} ({$tenant->formattedCnpj()}).", $tenant,
                AuditTrail::diff([], $this->snapshot($tenant)));

            // Seat of the first manager: the limit does not block the registration itself.
            $this->users->invite($tenant, $managerName, $managerEmail, UserRole::Manager, $admin);

            return $tenant;
        });

        return $tenant;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Tenant $tenant, array $data, User $admin): Tenant
    {
        $before = $this->snapshot($tenant);

        DB::transaction(function () use ($tenant, $data, $admin, $before) {
            $this->fill($tenant, $this->values($data));
            $changes = AuditTrail::diff($before, $this->snapshot($tenant));

            $registration = array_intersect_key($changes, array_flip(self::REGISTRATION_FIELDS));
            $plan = array_intersect_key($changes, array_flip(self::PLAN_FIELDS));

            if ($registration !== []) {
                $this->audit->record($tenant, AuditAction::TenantUpdated, $admin, 'Dados cadastrais alterados: '.implode(', ', array_keys($registration)).'.', $tenant, $registration);
            }

            if ($plan !== []) {
                $this->audit->record($tenant, AuditAction::PlanChanged, $admin, 'Plano, limites ou assinatura alterados: '.implode(', ', array_keys($plan)).'.', $tenant, $plan);
            }
        });

        return $tenant;
    }

    /**
     * Normalizes the form data: IBGE code from city + UF, plan suggested by
     * the kind of client and population, limits from the plan when blank.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data): array
    {
        $type = TenantType::from($data['type']);
        $subtype = $type === TenantType::PublicBody && ! empty($data['subtype']) ? PublicBodySubtype::from($data['subtype']) : null;
        $population = isset($data['population']) && $data['population'] !== '' ? (int) $data['population'] : null;
        $state = BrazilianState::from(strtoupper($data['state']));

        $matches = Municipality::matching($data['city'], $state->value);

        if ($matches->count() !== 1) {
            throw new BusinessRuleViolation("Município \"{$data['city']}\" não encontrado na lista do IBGE para a UF {$state->value}. Confira o nome.", 422,
                ['errors' => ['city' => ['Município não encontrado na lista do IBGE para a UF informada.']]]);
        }

        $plan = ! empty($data['plan']) ? SubscriptionPlan::from($data['plan']) : SubscriptionPlan::suggest($type, $subtype, $population);
        $defaults = $plan->defaultLimits();

        return [
            'type' => $type,
            'subtype' => $subtype,
            'sphere' => $type === TenantType::PublicBody && ! empty($data['sphere']) ? GovernmentSphere::from($data['sphere']) : null,
            'legal_name' => trim($data['legal_name']),
            'cnpj' => Cnpj::normalize($data['cnpj']),
            'city' => $matches->first()->name,
            'state' => $state,
            'ibge_city_code' => $matches->first()->ibge_code,
            'population' => $population,
            'plan' => $plan,
            'max_users' => self::limit($data, 'max_users', $defaults['max_users']),
            'max_analyses_per_year' => self::limit($data, 'max_analyses_per_year', $defaults['max_analyses_per_year']),
            'max_contracts' => self::limit($data, 'max_contracts', $defaults['max_contracts']),
            'subscription_starts_on' => $data['subscription_starts_on'] ?? null ?: null,
            'subscription_ends_on' => $data['subscription_ends_on'] ?? null ?: null,
            'subscription_status' => SubscriptionStatus::from($data['subscription_status'] ?? SubscriptionStatus::Active->value),
        ];
    }

    /** Blank = the plan's default; "sem_limite" = no limit. */
    private static function limit(array $data, string $key, ?int $default): ?int
    {
        $value = $data[$key] ?? null;

        return match (true) {
            $value === null || $value === '' => $default,
            $value === 'sem_limite' => null,
            default => (int) $value,
        };
    }

    /** @param array<string, mixed> $values */
    private function fill(Tenant $tenant, array $values): void
    {
        try {
            $tenant->forceFill($values)->save();
        } catch (InvalidArgumentException $e) {
            throw new BusinessRuleViolation($e->getMessage(), 422);
        }
    }

    /**
     * Values as stored (enum value, Y-m-d), for the audit trail.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Tenant $tenant): array
    {
        $snapshot = [];

        foreach ([...self::REGISTRATION_FIELDS, ...self::PLAN_FIELDS] as $field) {
            $value = $tenant->getAttribute($field);
            $snapshot[$field] = match (true) {
                $value instanceof \BackedEnum => $value->value,
                $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                default => $value,
            };
        }

        return $snapshot;
    }
}
