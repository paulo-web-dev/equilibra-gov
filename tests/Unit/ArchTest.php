<?php

use App\Models\Municipality;
use App\Models\MunicipalParameter;
use App\Models\ParameterRevision;
use App\Models\TaxParameter;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\BelongsToTenant;

arch('business models are tenant-scoped')
    ->expect('App\Models')
    ->toUseTrait(BelongsToTenant::class)
    ->ignoring([
        Tenant::class,       // tenancy root
        User::class,         // resolved before the tenant is known (see User docblock)
        TaxParameter::class, // global normative data
        MunicipalParameter::class, // global per-municipality rules (IBGE code)
        Municipality::class,       // IBGE list of municipalities (reference data)
        ParameterRevision::class,  // history of the global parameters
    ]);

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('enums are backed')
    ->expect('App\Enums')
    ->toBeStringBackedEnums();

arch('the calculation domain is pure: no HTTP, no Eloquent, no framework helpers')
    ->expect('App\Domain')
    ->not->toUse([
        'App\Models',
        'App\Http',
        'Illuminate\Database',
        'Illuminate\Http',
        'Illuminate\Support\Facades',
        'config', 'app', 'request', 'now', 'today', 'env', 'resolve',
        'floatval', 'round', 'number_format',
    ]);
