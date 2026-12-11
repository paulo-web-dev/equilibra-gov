<?php

use Tests\Support\BrasilApiFake;

it('shows the registry data and fills MEI', function () {
    $this->travelTo('2026-12-11 10:00:00');
    BrasilApiFake::answer(BrasilApiFake::mei());

    $this->artisan('equilibra:cnpj', ['cnpj' => '11.222.333/0001-81'])
        ->expectsOutputToContain('11.222.333/0001-81')
        ->expectsOutputToContain('Receita Federal via BrasilAPI, consulta em 11/12/2026')
        ->expectsOutputToContain('Regime preenchido: Microempreendedor individual (MEI)')
        ->assertSuccessful();
});

it('leaves presumido × real to the user, with the ECF hint', function () {
    BrasilApiFake::answer(BrasilApiFake::company());

    $this->artisan('equilibra:cnpj', ['cnpj' => '11222333000181'])
        ->expectsOutputToContain('Regime: fica para o usuário escolher')
        ->expectsOutputToContain('2023: LUCRO REAL; 2024: LUCRO REAL')
        ->expectsOutputToContain('[Atenção]')
        ->assertSuccessful();
});

it('prints JSON', function () {
    BrasilApiFake::answer(BrasilApiFake::simples());

    $this->artisan('equilibra:cnpj', ['cnpj' => '11222333000181', '--json' => true])
        ->expectsOutputToContain('"opted": true')
        ->assertSuccessful();
});

it('fails clearly on invalid, unknown or unreachable CNPJs', function (Closure $fake, string $cnpj, string $message) {
    $fake();

    $this->artisan('equilibra:cnpj', ['cnpj' => $cnpj])
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    'invalid' => [fn () => null, '11222333000182', 'CNPJ inválido'],
    'unknown' => [fn () => BrasilApiFake::answer(404), '11222333000181', 'CNPJ não encontrado'],
    'down' => [fn () => BrasilApiFake::down(), '11222333000181', 'Consulta indisponível'],
]);
