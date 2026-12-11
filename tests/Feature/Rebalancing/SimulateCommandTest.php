<?php

use App\Models\MunicipalParameter;
use Database\Seeders\TaxParameterSeeder;

beforeEach(fn () => $this->seed(TaxParameterSeeder::class));

it('prints the result and the calculation memory for both scenarios by default', function () {
    $this->artisan('equilibra:simular', [
        '--valor' => '1000000.00',
        '--regime' => 'lucro_presumido',
        '--materiais' => '10',
        '--iss' => '5',
        '--data-proposta' => '2024-06-10',
    ])
        ->expectsOutputToContain('Cenário principal')
        ->expectsOutputToContain('Cenário alternativo')
        ->expectsOutputToContain('+1,7562%')
        ->expectsOutputToContain('+1,6838%')
        ->expectsOutputToContain('Memória de cálculo')
        ->expectsOutputToContain('Pedido da contratada')
        ->expectsOutputToContain('Fazenda municipal')
        ->assertSuccessful();
});

it('accepts senado/tcu as scenario aliases', function (string $alias, string $expected) {
    $this->artisan('equilibra:simular', [
        '--valor' => '1000000.00', '--regime' => 'lucro_real', '--materiais' => '10', '--iss' => '5', '--cenario' => $alias,
    ])
        ->expectsOutputToContain($expected)
        ->assertSuccessful();
})->with([
    ['senado', '−3,5216%'],
    ['tcu', '−3,5904%'],
]);

it('accepts the ISS base rule and the Acórdão premises as options', function () {
    $this->artisan('equilibra:simular', [
        '--valor' => '1000000.00', '--regime' => 'lucro_presumido', '--materiais' => '10', '--iss' => '5',
        '--cenario' => 'senado', '--iss-sem-ibs-cbs' => true, '--k' => '1.15', '--icms-materiais' => '18',
    ])
        ->expectsOutputToContain('+1,4533%')
        ->expectsOutputToContain('ISS sem IBS/CBS na base')
        ->assertSuccessful();
});

it('reads the ISS base rule of the municipality', function () {
    MunicipalParameter::create([
        'ibge_city_code' => '3550308', 'city' => 'São Paulo', 'state' => 'SP',
        'iss_includes_ibs_cbs' => false, 'iss_rule_confirmed' => true,
    ]);

    $this->artisan('equilibra:simular', [
        '--valor' => '1000000.00', '--regime' => 'lucro_presumido', '--materiais' => '10', '--iss' => '5',
        '--cenario' => 'senado', '--municipio' => '3550308',
    ])
        ->expectsOutputToContain('+1,4533%')
        ->expectsOutputToContain('São Paulo/SP')
        ->doesntExpectOutputToContain('Fazenda municipal')
        ->assertSuccessful();
});

it('simulates the combined 6x1 impact when labor cost is given', function () {
    $this->artisan('equilibra:simular', [
        '--valor' => '1000000.00', '--regime' => 'lucro_real', '--materiais' => '10', '--iss' => '5',
        '--cenario' => 'senado', '--mao-de-obra' => '750000.00',
    ])
        ->expectsOutputToContain('Jornada (EC 141/2026)')
        ->expectsOutputToContain('+4,7619%')
        ->expectsOutputToContain('+3,5714%')
        ->expectsOutputToContain('−0,0754%')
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
    [['--valor' => '1000', '--regime' => 'lucro_real', '--municipio' => '12'], 'IBGE'],
]);
