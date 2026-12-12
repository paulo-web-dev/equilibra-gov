<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\BrazilianState;
use App\Enums\GovernmentSphere;
use App\Enums\PublicBodySubtype;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Enums\TaxRegime;
use App\Enums\TenantType;
use App\Support\Cnpj;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * An organization using the platform: a public body (Órgão Público module) or
 * a company (Empresário module). Root of the tenancy model, so it is not
 * tenant-scoped itself.
 *
 * @property int $id
 * @property TenantType $type
 * @property PublicBodySubtype|null $subtype
 * @property string $legal_name
 * @property string $cnpj
 * @property string $city
 * @property string|null $ibge_city_code
 * @property BrazilianState $state
 * @property GovernmentSphere|null $sphere
 * @property int|null $population
 * @property SubscriptionPlan|null $plan
 * @property int|null $max_users null = no limit
 * @property int|null $max_analyses_per_year null = no limit
 * @property int|null $max_contracts null = no limit (contracts registered in the account)
 * @property TaxRegime|null $tax_regime company: regime informed by the company itself
 * @property string|null $cnae_code company: main CNAE, from the Receita Federal
 * @property string|null $cnae_description
 * @property array<string, mixed>|null $registry company: Receita Federal snapshot (CompanyRegistration::toArray)
 * @property Carbon|null $subscription_starts_on
 * @property Carbon|null $subscription_ends_on
 * @property SubscriptionStatus $subscription_status as set by the super admin; see subscriptionStatus()
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /** Known before the first read (strict mode: a tenant made in memory has these columns too). */
    protected $attributes = [
        'sphere' => null,
        'population' => null,
        'plan' => null,
        'max_users' => null,
        'max_analyses_per_year' => null,
        'max_contracts' => null,
        'tax_regime' => null,
        'cnae_code' => null,
        'cnae_description' => null,
        'registry' => null,
        'subscription_starts_on' => null,
        'subscription_ends_on' => null,
        'subscription_status' => 'ativo',
    ];

    /** Plan, limits and subscription are not here: only the super admin sets them (forceFill). */
    protected $fillable = [
        'type',
        'subtype',
        'sphere',
        'legal_name',
        'cnpj',
        'city',
        'ibge_city_code',
        'state',
        'population',
    ];

    protected function casts(): array
    {
        return [
            'type' => TenantType::class,
            'subtype' => PublicBodySubtype::class,
            'state' => BrazilianState::class,
            'sphere' => GovernmentSphere::class,
            'population' => 'integer',
            'plan' => SubscriptionPlan::class,
            'max_users' => 'integer',
            'max_analyses_per_year' => 'integer',
            'max_contracts' => 'integer',
            'tax_regime' => TaxRegime::class,
            'registry' => 'array',
            'subscription_starts_on' => DateOnly::class,
            'subscription_ends_on' => DateOnly::class,
            'subscription_status' => SubscriptionStatus::class,
            'first_report_viewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Tenant $tenant): void {
            if (! Cnpj::isValid($tenant->cnpj)) {
                throw new InvalidArgumentException("CNPJ inválido: {$tenant->cnpj}.");
            }

            if ($tenant->type === TenantType::PublicBody && $tenant->subtype === null) {
                throw new InvalidArgumentException('Órgão público exige subtipo (prefeitura, câmara, autarquia, fundo, consórcio ou instituto de previdência).');
            }

            if ($tenant->type === TenantType::Company && ($tenant->subtype !== null || $tenant->sphere !== null)) {
                throw new InvalidArgumentException('Empresa não possui tipo nem esfera de órgão público.');
            }

            if ($tenant->type !== TenantType::Company && $tenant->tax_regime !== null) {
                throw new InvalidArgumentException('Regime tributário próprio só se aplica a cliente empresa.');
            }

            if ($tenant->plan !== null && ! $tenant->plan->fits($tenant->type)) {
                throw new InvalidArgumentException("O plano \"{$tenant->plan->label()}\" não se aplica a {$tenant->type->label()}.");
            }

            if ($tenant->subscription_starts_on !== null && $tenant->subscription_ends_on !== null
                && $tenant->subscription_ends_on->lt($tenant->subscription_starts_on)) {
                throw new InvalidArgumentException('O fim da assinatura não pode ser anterior ao início.');
            }
        });
    }

    /**
     * @return Attribute<string, string>
     */
    protected function cnpj(): Attribute
    {
        return Attribute::make(set: fn (string $value) => Cnpj::normalize($value));
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /**
     * Effective situation: suspended stays suspended; an active or trial
     * subscription past its end date is expired.
     */
    public function subscriptionStatus(?Carbon $today = null): SubscriptionStatus
    {
        $status = $this->subscription_status ?? SubscriptionStatus::Active;
        $today ??= Carbon::today();

        if (in_array($status, [SubscriptionStatus::Active, SubscriptionStatus::Trial], true)
            && $this->subscription_ends_on !== null && $this->subscription_ends_on->lt($today->copy()->startOfDay())) {
            return SubscriptionStatus::Expired;
        }

        return $status;
    }

    /** Suspended or expired: the client only reads. */
    public function isReadOnly(): bool
    {
        return $this->subscriptionStatus()->isReadOnly();
    }

    public function readOnlyMessage(): ?string
    {
        return match ($this->subscriptionStatus()) {
            SubscriptionStatus::Suspended => 'Assinatura suspensa: o acesso está somente para leitura. Fale com o suporte do Equilibra.gov.',
            SubscriptionStatus::Expired => 'Assinatura vencida'.($this->subscription_ends_on ? ' em '.$this->subscription_ends_on->format('d/m/Y') : '').': o acesso está somente para leitura. Fale com o suporte do Equilibra.gov para renovar.',
            default => null,
        };
    }

    /** "Prefeitura · Municipal" / "Empresa". */
    public function kindLabel(): string
    {
        return $this->isPublicBody()
            ? collect([$this->subtype?->label(), $this->sphere?->label()])->filter()->implode(' · ')
            : $this->type->label();
    }

    public function isCompany(): bool
    {
        return $this->type === TenantType::Company;
    }

    public function isPublicBody(): bool
    {
        return $this->type === TenantType::PublicBody;
    }

    public function formattedCnpj(): string
    {
        return Cnpj::format($this->cnpj);
    }
}
