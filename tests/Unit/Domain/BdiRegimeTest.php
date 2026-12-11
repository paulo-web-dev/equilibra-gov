<?php

use App\Domain\Enrichment\BdiRegime;
use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Enums\TaxRegime;

it('reads 0,65 + 3,00 = 3,65% as cumulative: lucro presumido, medium confidence', function () {
    [$candidate, $alerts] = BdiRegime::suggest('0.6500', '3.0000', null);

    expect($candidate->regime)->toBe(TaxRegime::PresumedProfit)
        ->and($candidate->source)->toBe(FieldSource::Bdi)
        ->and($candidate->confidence)->toBe(Confidence::Medium)
        ->and($candidate->detail)->toBe('PIS (0,65%) + Cofins (3%) no BDI = 3,65%, regime cumulativo de PIS/Cofins: sugere lucro presumido (ou lucro real com receita que continua cumulativa, art. 10 da Lei 10.833/2003)')
        ->and($alerts)->toBe([]);
});

it('reads 1,65 + 7,60 = 9,25% as non-cumulative: lucro real', function () {
    [$candidate] = BdiRegime::suggest('1.6500', '7.6000', null);

    expect($candidate->regime)->toBe(TaxRegime::RealProfit)
        ->and($candidate->detail)->toContain('= 9,25% (alíquota nominal), regime não cumulativo');
});

it('reads a lower effective non-cumulative rate as lucro real', function (string $pis, string $cofins, string $total) {
    [$candidate] = BdiRegime::suggest($pis, $cofins, null);

    expect($candidate->regime)->toBe(TaxRegime::RealProfit)
        ->and($candidate->detail)->toContain("= {$total} (alíquota efetiva, abaixo dos 9,25% nominais pelos créditos)");
})->with([
    ['1.2000', '5.5000', '6,7%'],
    ['0.8000', '3.0000', '3,8%'],
]);

it('accepts PIS + Cofins in a single line', function (string $combined, TaxRegime $expected) {
    [$candidate] = BdiRegime::suggest(null, null, $combined);

    expect($candidate->regime)->toBe($expected)
        ->and($candidate->detail)->toStartWith('PIS + Cofins no BDI = ');
})->with([
    ['3.6500', TaxRegime::PresumedProfit],
    ['9.2500', TaxRegime::RealProfit],
]);

it('does not suggest a regime when the BDI does not support one', function (?string $pis, ?string $cofins, ?string $combined, ?string $alert) {
    [$candidate, $alerts] = BdiRegime::suggest($pis, $cofins, $combined);

    expect($candidate)->toBeNull()
        ->and(array_map(fn ($a) => $a->code, $alerts))->toBe($alert === null ? [] : [$alert]);
})->with([
    'nothing' => [null, null, null, null],
    'only PIS' => ['0.6500', null, null, 'bdi_pis_cofins_incomplete'],
    'zero' => ['0.0000', '0.0000', null, 'bdi_pis_cofins_zero'],
    'below 3,65 (DAS share?)' => ['0.2800', '1.2800', null, 'bdi_pis_cofins_unclear'],
    'above 9,25' => ['1.6500', '9.0000', null, 'bdi_pis_cofins_unclear'],
]);
