<?php

namespace App\Enums;

/**
 * Subtype of a public-body tenant. Required when the tenant type is
 * {@see TenantType::PublicBody} and forbidden otherwise.
 */
enum PublicBodySubtype: string
{
    case CityHall = 'prefeitura';
    case CityCouncil = 'camara';
    case Autarchy = 'autarquia';
    case Fund = 'fundo';
    case Consortium = 'consorcio';
    case PensionInstitute = 'instituto_previdencia';
    case Other = 'outro';

    public function label(): string
    {
        return match ($this) {
            self::CityHall => 'Prefeitura',
            self::CityCouncil => 'Câmara Municipal',
            self::Autarchy => 'Autarquia',
            self::Fund => 'Fundo',
            self::Consortium => 'Consórcio público',
            self::PensionInstitute => 'Instituto de previdência',
            self::Other => 'Outro',
        };
    }
}
