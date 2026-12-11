<?php

use App\Enums\BrazilianState;
use App\Models\Municipality;
use Database\Seeders\MunicipalitySeeder;

/*
| The IBGE list in database/data/municipios_ibge.csv (localidades API, 11/12/2026).
*/

it('has every Brazilian municipality, once, in its UF', function () {
    $rows = collect(MunicipalitySeeder::rows());

    expect($rows)->toHaveCount(5571)   // 5.570 + Boa Esperança do Norte/MT, installed in 2025
        ->and($rows->pluck('ibge_code')->unique())->toHaveCount(5571)
        ->and($rows->pluck('state')->unique()->sort()->values()->all())
        ->toBe(collect(BrazilianState::cases())->map->value->sort()->values()->all());

    $rows->each(fn ($r) => expect($r['ibge_code'])->toMatch('/^\d{7}$/')->and($r['name'])->not->toBe(''));

    // The first two digits of the code are the UF code: one prefix per UF.
    $prefixes = $rows->groupBy('state')->map(fn ($g) => $g->map(fn ($r) => substr($r['ibge_code'], 0, 2))->unique()->values()->all());
    expect($prefixes->every(fn ($p) => count($p) === 1))->toBeTrue()
        ->and($prefixes->flatten()->unique())->toHaveCount(27);

    // Names are unique within a UF even after removing accents and case.
    expect($rows->map(fn ($r) => $r['state'].'|'.$r['search_name'])->duplicates())->toBeEmpty();
});

it('contains known municipalities', function (string $code, string $name, string $state) {
    expect(collect(MunicipalitySeeder::rows())->firstWhere('ibge_code', $code))
        ->toMatchArray(['name' => $name, 'state' => $state]);
})->with([
    ['3550308', 'São Paulo', 'SP'],
    ['5300108', 'Brasília', 'DF'],
    ['3545803', "Santa Bárbara d'Oeste", 'SP'],
    ['5101837', 'Boa Esperança do Norte', 'MT'],
    ['2605459', 'Fernando de Noronha', 'PE'],
]);

it('seeds idempotently and finds by name and UF', function () {
    $this->seed(MunicipalitySeeder::class);
    $this->seed(MunicipalitySeeder::class);

    expect(Municipality::count())->toBe(5571)
        ->and(Municipality::matching('SÃO PAULO', 'sp')->sole()->ibge_code)->toBe('3550308')
        ->and(Municipality::matching('Bom Jesus')->count())->toBe(5)
        ->and(Municipality::matching('Bom Jesus', 'RS')->sole()->ibge_code)->toBe('4302303');
});
