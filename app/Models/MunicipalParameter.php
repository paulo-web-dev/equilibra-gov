<?php

namespace App\Models;

use App\Domain\Rebalancing\Data\MunicipalIssRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Rules of a municipality used by the engine, keyed by the IBGE city code.
 *
 * Global reference data (not tenant-scoped): the ISS rule belongs to the
 * municipality and is the same for every tenant that contracts there.
 *
 * @property int $id
 * @property string $ibge_city_code
 * @property string $city
 * @property string $state
 * @property bool $iss_includes_ibs_cbs
 * @property bool $iss_rule_confirmed
 * @property string|null $legal_source
 */
class MunicipalParameter extends Model
{
    protected $table = 'parametros_municipais';

    protected $fillable = [
        'ibge_city_code',
        'city',
        'state',
        'iss_includes_ibs_cbs',
        'iss_rule_confirmed',
        'legal_source',
    ];

    protected $attributes = [
        'iss_includes_ibs_cbs' => true,
        'iss_rule_confirmed' => false,
    ];

    protected function casts(): array
    {
        return [
            'iss_includes_ibs_cbs' => 'boolean',
            'iss_rule_confirmed' => 'boolean',
        ];
    }

    public static function isValidIbgeCode(string $code): bool
    {
        return preg_match('/^\d{7}$/', $code) === 1;
    }

    public function toIssRule(): MunicipalIssRule
    {
        return new MunicipalIssRule(
            includesIbsCbs: $this->iss_includes_ibs_cbs,
            confirmed: $this->iss_rule_confirmed,
            source: trim(sprintf('%s/%s%s', $this->city, $this->state, $this->legal_source ? ' — '.$this->legal_source : '')),
        );
    }
}
