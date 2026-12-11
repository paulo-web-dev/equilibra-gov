<?php

use App\Domain\Extraction\TextRepair;

it('repairs Windows-1252 text read as Mac Roman (the PDF font encoding)', function (string $broken, string $expected) {
    expect(TextRepair::repair($broken))->toBe($expected);
})->with([
    ['licitaÁ„o', 'licitação'],
    ['Objeto: contrataÁ„o de empresa para execuÁ„o de obras', 'Objeto: contratação de empresa para execução de obras'],
    ['CONTRATA«√O', 'CONTRATAÇÃO'],
    ['ConcorrÍncia EletrÙnica', 'Concorrência Eletrônica'],
    ['MunicÌpio de MonÁıes', 'Município de Monções'],
    ["CONCORR\u{00A0}NCIA ELETR‘NICA", 'CONCORRÊNCIA ELETRÔNICA'],
    ['A«’ES e C”DIGO', 'AÇÕES e CÓDIGO'],
    ['ˆ', 'ö'], // Mac Roman 0xF6
]);

it('repairs UTF-8 read as Windows-1252', function () {
    expect(TextRepair::repair('licitaÃ§Ã£o e execuÃ§Ã£o, nÂº 12'))->toBe('licitação e execução, nº 12');
});

it('never touches correct Portuguese', function (string $text) {
    expect(TextRepair::repair($text))->toBe($text);
})->with([
    'ÁGUA E ESGOTO',
    'Não há reajuste; São Paulo/SP',
    'AÇÃO, EDIÇÃO, MANUTENÇÃO',
    'Município de Monções — cláusula 10.24: “tributos”',
    'R$ 1.500.000,00 (um milhão e quinhentos mil reais) – 5,00%',
    'nº 90001/2026, 1º termo aditivo, 2ª via, 25 °C',
    "Prefeitura\u{00A0}Municipal, R$\u{00A0}1.000,00",
    'Santa Bárbara d’Oeste, SANTA BÁRBARA D’OESTE',
    '“contrato” e «aditivo»',
]);

it('keeps a correct word next to a broken one', function () {
    expect(TextRepair::repair('não haverá licitaÁ„o'))->toBe('não haverá licitação');
});

it('scrubs invalid UTF-8 and control characters, and composes accents', function () {
    expect(TextRepair::repair("lici\x00ta\x07ção"))->toBe('licitação')
        ->and(TextRepair::repair("cont\xC3rato"))->toBe('cont?rato')
        ->and(TextRepair::repair("execuc\u{0327}a\u{0303}o"))->toBe('execução')
        ->and(TextRepair::repair(null))->toBeNull()
        ->and(TextRepair::repair("linha 1\nlinha\t2"))->toBe("linha 1\nlinha\t2");
});
