<?php

use App\Enums\PublicBodySubtype;
use App\Models\Tenant;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('requires authentication', function () {
    $this->getJson('/api/me')->assertUnauthorized();
});

it('returns the user and their tenant', function () {
    $tenant = Tenant::factory()->publicBody(PublicBodySubtype::CityCouncil)->create(['cnpj' => '11222333000181']);
    $user = User::factory()->for($tenant)->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.tenant.type', 'orgao_publico')
        ->assertJsonPath('data.tenant.subtype', 'camara')
        ->assertJsonPath('data.tenant.subtype_label', 'Câmara Municipal')
        ->assertJsonPath('data.tenant.cnpj', '11.222.333/0001-81');
});

it('works with a real Sanctum bearer token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('teste')->plainTextToken;

    $this->withToken($token)->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.tenant.id', $user->tenant_id);
});
