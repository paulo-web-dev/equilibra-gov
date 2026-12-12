<?php

use App\Enums\PublicBodySubtype;
use App\Enums\TenantType;
use App\Models\Tenant;
use App\Models\User;

it('accepts every public-body subtype', function (PublicBodySubtype $subtype) {
    $tenant = Tenant::factory()->publicBody($subtype)->create();

    expect($tenant->fresh())
        ->type->toBe(TenantType::PublicBody)
        ->subtype->toBe($subtype);
})->with(PublicBodySubtype::cases());

it('creates a company tenant without subtype', function () {
    $tenant = Tenant::factory()->company()->create();

    expect($tenant->fresh())
        ->type->toBe(TenantType::Company)
        ->subtype->toBeNull()
        ->isPublicBody()->toBeFalse();
});

it('stores the CNPJ normalized and formats it back', function () {
    $tenant = Tenant::factory()->create(['cnpj' => '12.abc.345/01de-35']);

    expect($tenant->fresh()->cnpj)->toBe('12ABC34501DE35')
        ->and($tenant->formattedCnpj())->toBe('12.ABC.345/01DE-35');
});

it('rejects an invalid CNPJ', function () {
    Tenant::factory()->create(['cnpj' => '11.222.333/0001-82']);
})->throws(InvalidArgumentException::class, 'CNPJ inválido');

it('requires a subtype for public bodies', function () {
    Tenant::factory()->create(['type' => TenantType::PublicBody, 'subtype' => null]);
})->throws(InvalidArgumentException::class, 'exige subtipo');

it('forbids a subtype for companies', function () {
    Tenant::factory()->company()->create(['subtype' => PublicBodySubtype::Fund]);
})->throws(InvalidArgumentException::class, 'não possui tipo nem esfera');

it('links users to their tenant', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->count(2)->for($tenant)->create();

    expect($tenant->users)->toHaveCount(2)
        ->each(fn ($user) => $user->tenant_id->toBe($tenant->id));
});

it('does not allow tenant_id through mass assignment on users', function () {
    expect((new User)->isFillable('tenant_id'))->toBeFalse();
});
