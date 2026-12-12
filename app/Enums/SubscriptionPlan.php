<?php

namespace App\Enums;

/**
 * Commercial plan of a client. The default limits of each plan live in
 * config/equilibra.php (plans) and are copied to the client, where the
 * super admin may change them one by one.
 */
enum SubscriptionPlan: string
{
    case UpTo10k = 'ate_10_mil';
    case From10kTo50k = 'de_10_a_50_mil';
    case Above50k = 'acima_50_mil';
    case CityCouncil = 'camara';
    // Business module (private companies).
    case CompanyFree = 'empresa_gratuito';
    case CompanyPro = 'empresa_pro';
    case Outsourcing = 'empresa_terceirizacao';
    case Custom = 'personalizado';

    public function label(): string
    {
        return match ($this) {
            self::UpTo10k => 'Município até 10 mil habitantes',
            self::From10kTo50k => 'Município de 10 a 50 mil habitantes',
            self::Above50k => 'Município acima de 50 mil habitantes',
            self::CityCouncil => 'Câmara Municipal',
            self::CompanyFree => 'Empresa · Gratuito (1 contrato)',
            self::CompanyPro => 'Empresa · Pro',
            self::Outsourcing => 'Empresa · Terceirização',
            self::Custom => 'Personalizado',
        };
    }

    /** @return array{max_users: int|null, max_analyses_per_year: int|null, max_contracts: int|null} */
    public function defaultLimits(): array
    {
        $limits = config("equilibra.plans.{$this->value}", []);

        return [
            'max_users' => $limits['max_users'] ?? null,
            'max_analyses_per_year' => $limits['max_analyses_per_year'] ?? null,
            'max_contracts' => $limits['max_contracts'] ?? null,
        ];
    }

    /** Whether the plan can be given to this kind of client ("personalizado" fits both). */
    public function fits(TenantType $type): bool
    {
        if ($this === self::Custom) {
            return true;
        }

        return in_array($this, [self::CompanyFree, self::CompanyPro, self::Outsourcing], true) === ($type === TenantType::Company);
    }

    /** @return list<self> */
    public static function forType(TenantType $type): array
    {
        return array_values(array_filter(self::cases(), fn (self $plan) => $plan->fits($type)));
    }

    /** Plan suggested by the kind of client and, for a municipality, its population. */
    public static function suggest(TenantType $type, ?PublicBodySubtype $subtype, ?int $population): self
    {
        if ($type === TenantType::Company) {
            return self::CompanyFree;
        }

        if ($subtype === PublicBodySubtype::CityCouncil) {
            return self::CityCouncil;
        }

        return match (true) {
            $population === null => self::Custom,
            $population <= 10000 => self::UpTo10k,
            $population <= 50000 => self::From10kTo50k,
            default => self::Above50k,
        };
    }
}
