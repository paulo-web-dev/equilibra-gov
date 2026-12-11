<?php

use App\Support\PlaceName;

it('ignores accents, case, apostrophes, hyphens and extra spaces', function (string $written, string $official) {
    expect(PlaceName::normalize($written))->toBe(PlaceName::normalize($official));
})->with([
    ['SÃO PAULO', 'São Paulo'],
    ['sao paulo', 'São Paulo'],
    ['Santa Barbara D Oeste', "Santa Bárbara d'Oeste"],
    ['Santa Bárbara d’Oeste', "Santa Bárbara d'Oeste"],
    ['Embu Guacu', 'Embu-Guaçu'],
    ['São João del-Rei', 'São João del Rei'],
    ['  Campinas  ', 'Campinas'],
    ['MOJI  MIRIM', 'Moji Mirim'],
]);

it('keeps different names different', function () {
    expect(PlaceName::normalize('Campinas'))->not->toBe(PlaceName::normalize('Campinas do Sul'))
        ->and(PlaceName::normalize('Mogi Mirim'))->not->toBe(PlaceName::normalize('Moji Mirim'));
});
