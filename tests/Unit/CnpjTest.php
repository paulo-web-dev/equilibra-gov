<?php

use App\Support\Cnpj;

it('validates numeric CNPJs with or without mask', function (string $cnpj) {
    expect(Cnpj::isValid($cnpj))->toBeTrue();
})->with([
    '11.222.333/0001-81',
    '11222333000181',
]);

it('validates alphanumeric CNPJs (IN RFB 2.229/2024)', function (string $cnpj) {
    expect(Cnpj::isValid($cnpj))->toBeTrue();
})->with([
    'RFB example, masked' => '12.ABC.345/01DE-35',
    'RFB example, lowercase raw' => '12abc34501de35',
]);

it('rejects invalid CNPJs', function (string $cnpj) {
    expect(Cnpj::isValid($cnpj))->toBeFalse();
})->with([
    'wrong check digit' => '11.222.333/0001-82',
    'wrong alphanumeric check digit' => '12.ABC.345/01DE-36',
    'letters in check digits' => '12ABC34501DEAB',
    'too short' => '1122233300018',
    'repeated digits' => '00000000000000',
    'empty' => '',
]);

it('normalizes and formats', function () {
    expect(Cnpj::normalize('12.abc.345/01de-35'))->toBe('12ABC34501DE35')
        ->and(Cnpj::format('11222333000181'))->toBe('11.222.333/0001-81')
        ->and(Cnpj::format('12ABC34501DE35'))->toBe('12.ABC.345/01DE-35');
});

it('computes check digits', function () {
    expect(Cnpj::checkDigits('112223330001'))->toBe('81')
        ->and(Cnpj::checkDigits('12ABC34501DE'))->toBe('35');
});
