<?php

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
    ]);

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('enums are backed')
    ->expect('App\Enums')
    ->toBeStringBackedEnums();
