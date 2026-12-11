<?php

namespace App\Models;

use App\Enums\BrazilianState;
use App\Enums\TaxRegime;
use App\Support\Cnpj;
use App\Tenancy\BelongsToTenant;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * A supplier (fornecedor) of the tenant.
 *
 * tax_regime may be unknown (null): the calculation engine must then report
 * the missing data instead of assuming a regime.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $cnpj
 * @property string $legal_name
 * @property string|null $trade_name
 * @property TaxRegime|null $tax_regime
 * @property bool|null $opts_regular_ibs_cbs
 * @property string|null $city
 * @property BrazilianState|null $state
 */
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'cnpj',
        'legal_name',
        'trade_name',
        'tax_regime',
        'opts_regular_ibs_cbs',
        'city',
        'state',
    ];

    protected function casts(): array
    {
        return [
            'tax_regime' => TaxRegime::class,
            'opts_regular_ibs_cbs' => 'boolean',
            'state' => BrazilianState::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Supplier $supplier): void {
            if (! Cnpj::isValid($supplier->cnpj)) {
                throw new InvalidArgumentException("CNPJ inválido: {$supplier->cnpj}.");
            }

            if ($supplier->opts_regular_ibs_cbs !== null && $supplier->tax_regime?->isSimples() !== true) {
                throw new InvalidArgumentException('A opção pelo regime regular de IBS/CBS só se aplica a optantes do Simples Nacional ou MEI.');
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
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function formattedCnpj(): string
    {
        return Cnpj::format($this->cnpj);
    }
}
