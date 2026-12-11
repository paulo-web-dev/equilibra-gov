<?php

use App\Domain\Support\Decimal;
use App\Domain\Support\Format;

it('rounds half up, away from zero', function (string $value, int $places, string $expected) {
    expect(Decimal::round($value, $places))->toBe($expected);
})->with([
    ['1.005', 2, '1.01'],
    ['1.004999', 2, '1.00'],
    ['-1.005', 2, '-1.01'],
    ['-1.004999', 2, '-1.00'],
    ['2.5', 0, '3'],
    ['1.23456789', 4, '1.2346'],
    ['-0.0001', 2, '0.00'],
    ['0', 4, '0.0000'],
]);

it('formats numbers the Brazilian way', function () {
    expect(Format::money('1234567.891'))->toBe('R$ 1.234.567,89')
        ->and(Format::money('-0.004'))->toBe('R$ 0,00')
        ->and(Format::money('-1500'))->toBe('−R$ 1.500,00')
        ->and(Format::percent('6.36120'))->toBe('6,3612%')
        ->and(Format::percent('-3.58180', 2))->toBe('−3,58%')
        ->and(Format::signedPercent('1.3906'))->toBe('+1,3906%')
        ->and(Format::signedPercent('0'))->toBe('0,0000%');
});

it('refuses to divide by zero', function () {
    Decimal::div('1', '0');
})->throws(DivisionByZeroError::class);
