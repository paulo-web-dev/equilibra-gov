<?php

namespace App\Models;

use App\Enums\BrazilianState;
use App\Enums\PublicBodySubtype;
use App\Enums\TenantType;
use App\Support\Cnpj;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'type',
        'subtype',
        'legal_name',
        'cnpj',
        'city',
        'ibge_city_code',
        'state',
    ];

    protected function casts(): array
    {
        return [
            'type' => TenantType::class,
            'subtype' => PublicBodySubtype::class,
            'state' => BrazilianState::class,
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

            if ($tenant->type === TenantType::Company && $tenant->subtype !== null) {
                throw new InvalidArgumentException('Empresa não possui subtipo de órgão público.');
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

    public function isPublicBody(): bool
    {
        return $this->type === TenantType::PublicBody;
    }

    public function formattedCnpj(): string
    {
        return Cnpj::format($this->cnpj);
    }
}
