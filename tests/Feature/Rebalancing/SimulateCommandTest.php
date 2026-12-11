<?php

use Database\Seeders\TaxParameterSeeder;

beforeEach(fn () => $this->seed(TaxParameterSeeder::class));

it('prints the result and the calculation memory for both scenarios by default', function () {
    $this->artisan('equilibra:simular', [
        '--valor' => '1000000.00',
        '--regime' => 'lucro_presumido',
        '--materiais' => '10',
        '--data-proposta' => '2024-06-10',
    ])
        ->expectsOutputToContain('Cenário principal')
        ->expectsOutputToContain('Cenário alternativo')
        ->expectsOutputToContain('+1,4400%')
        ->expectsOutputToContain('+1,3906%')
        ->expectsOutputToContain('Memória de cálculo')
        ->expectsOutputToContain('Pedido da contratada')
        ->assertSuccessful();
});

it('accepts senado/tcu as scenario aliases', function (string $alias, string $expected) {
    $this->artisan('equilibra:simular', [
        '--valor' => '1000000.00',
        '--regime' => 'lucro_real',
        '--materiais' => '10',
        '--cenario' => $alias,
    ])
        ->expectsOutputToContain($expected)
        ->assertSuccessful();
})->with([
    ['senado', '−3,5310%'],
    ['tcu', '−3,5818%'],
]);

it('simulates the combined 6x1 impact when labor cost is given', function () {
    $this->artisan('equilibra:simular', [
        '--valor' => '1000000.00',
        '--regime' => 'lucro_real',
        '--materiais' => '10',
        '--cenario' => 'tcu',
        '--mao-de-obra' => '700000.00',
    ])
        ->expectsOutputToContain('Jornada (EC 141/2026)')
        ->expectsOutputToContain('+4,7619%')
        ->expectsOutputToContain('−0,0364%')
        ->assertSuccessful();
});

it('shows blocking alerts for Simples Nacional', function () {
    $this->artisan('equilibra:simular', ['--valor' => '1000.00', '--regime' => 'simples_nacional', '--cenario' => 'tcu'])
        ->expectsOutputToContain('Não calculado')
        ->expectsOutputToContain('DAS')
        ->assertSuccessful();
});

it('fails with a clear message on invalid input', function (array $options, string $message) {
    $this->artisan('equilibra:simular', $options)
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    [['--regime' => 'lucro_real'], 'valor-base'],
    [['--valor' => '1000', '--regime' => 'lucro_imaginario'], 'regime'],
    [['--valor' => '1000', '--regime' => 'lucro_real', '--cenario' => 'stf'], 'cenário'],
    [['--valor' => '1000', '--regime' => 'lucro_real', '--ano' => '2028'], 'Não há parâmetros tributários de 2028'],
]);
