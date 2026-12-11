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

it('does not suggest a regime between 3,65% and 9,25% (exclusive): possible lucro real with cumulative revenue', function (?string $pis, ?string $cofins, ?string $combined, string $total) {
    [$candidate, $alerts] = BdiRegime::suggest($pis, $cofins, $combined);

    expect($candidate)->toBeNull()
        ->and($alerts)->toHaveCount(1)
        ->and($alerts[0]->code)->toBe('bdi_pis_cofins_ambiguous')
        ->and($alerts[0]->message)->toContain("= {$total}, entre 3,65% e 9,25%: possível lucro real com receitas no regime cumulativo (art. 10 da Lei 10.833/2003)");
})->with([
    'just above 3,65' => ['0.6600', '3.0000', null, '3,66%'],
    'effective after credits' => ['1.2000', '5.5000', null, '6,7%'],
    'just below 9,25' => [null, null, '9.2400', '9,24%'],
]);

it('keeps the edges: exactly 3,65% is cumulative and exactly 9,25% non-cumulative', function () {
    expect(BdiRegime::suggest(null, null, '3.6500')[0]->regime)->toBe(TaxRegime::PresumedProfit)
        ->and(BdiRegime::suggest(null, null, '9.2500')[0]->regime)->toBe(TaxRegime::RealProfit);
});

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
