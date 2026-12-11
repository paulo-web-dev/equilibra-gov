<?php

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'gestor@prefeitura.test', 'password' => 'segredo-forte']);
});

it('issues a token that authenticates tenant endpoints', function () {
    $response = $this->postJson('/api/auth/tokens', [
        'email' => 'gestor@prefeitura.test',
        'password' => 'segredo-forte',
        'device_name' => 'integração ERP',
    ])
        ->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.email', 'gestor@prefeitura.test')
        ->assertJsonPath('user.tenant.id', $this->user->tenant_id);

    expect(PersonalAccessToken::sole()->name)->toBe('integração ERP');

    $this->withToken($response->json('token'))->getJson('/api/suppliers')->assertOk();
});

it('rejects wrong credentials without telling which one is wrong', function (string $email, string $password) {
    $this->postJson('/api/auth/tokens', ['email' => $email, 'password' => $password, 'device_name' => 'x'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'As credenciais informadas não conferem.']);

    expect(PersonalAccessToken::count())->toBe(0);
})->with([
    'wrong password' => ['gestor@prefeitura.test', 'errada'],
    'unknown e-mail' => ['ninguem@prefeitura.test', 'segredo-forte'],
]);

it('requires the device name', function () {
    $this->postJson('/api/auth/tokens', ['email' => 'gestor@prefeitura.test', 'password' => 'segredo-forte'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['device_name' => 'O campo nome do dispositivo é obrigatório.']);
});

it('throttles repeated attempts', function () {
    $payload = ['email' => 'gestor@prefeitura.test', 'password' => 'errada', 'device_name' => 'x'];

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/auth/tokens', $payload)->assertUnprocessable();
    }

    $this->postJson('/api/auth/tokens', $payload)
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Muitas tentativas. Aguarde um instante e tente novamente.');
});

it('revokes only the current token', function () {
    $current = $this->user->createToken('celular')->plainTextToken;
    $this->user->createToken('notebook');

    $this->withToken($current)->deleteJson('/api/auth/tokens/current')->assertNoContent();

    expect(PersonalAccessToken::pluck('name')->all())->toBe(['notebook']);

    app('auth')->forgetGuards();

    $this->withToken($current)->getJson('/api/me')->assertUnauthorized();
});
