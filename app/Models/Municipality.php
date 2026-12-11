<?php

namespace App\Models;

use App\Support\PlaceName;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Brazilian municipality as published by IBGE (code, name, UF).
 *
 * Global reference data, shared by every tenant (approved exception to the
 * tenant_id rule, like parametros_municipais): the IBGE code of a city does
 * not depend on who analyzes the contract.
 *
 * @property string $ibge_code
 * @property string $name
 * @property string $state
 * @property string $search_name
 */
class Municipality extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'ibge_code';

    protected $keyType = 'string';

    protected $fillable = ['ibge_code', 'name', 'state', 'search_name'];

    protected static function booted(): void
    {
        static::saving(function (Municipality $municipality) {
            $municipality->search_name = PlaceName::normalize($municipality->name);
        });
    }

    /**
     * Municipalities with this name (ignoring accents and case), in the UF when
     * given. Within one UF a name is unique; without the UF there may be several.
     *
     * @return Collection<int, Municipality>
     */
    public static function matching(string $name, ?string $state = null): Collection
    {
        return static::query()
            ->where('search_name', PlaceName::normalize($name))
            ->when($state !== null, fn ($q) => $q->where('state', strtoupper($state)))
            ->orderBy('state')
            ->get();
    }
}
