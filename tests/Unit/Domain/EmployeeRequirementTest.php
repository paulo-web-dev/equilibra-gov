<?php

use App\Domain\Workweek\EmployeeRequirement;
use App\Enums\TaxRegime;

it('requires an employee for the workweek of MEI and Simples Nacional contractors', function (?TaxRegime $regime, ?bool $hasEmployee, bool $applies, bool $missing, ?string $note) {
    $check = EmployeeRequirement::check($regime, $hasEmployee);

    expect($check->applies)->toBe($applies)
        ->and($check->missing)->toBe($missing)
        ->and($check->note)->toBe($note)
        ->and($check->reason === null)->toBe($applies);

    if (! $applies) {
        expect($check->reason)->toStartWith('Jornada não se aplica sem empregado.');
    }
})->with([
    'MEI com empregado: 1 empregado' => [TaxRegime::Mei, true, true, false, 'Contratada MEI com empregado na execução: cálculo para 1 empregado, o máximo que o MEI pode contratar (LC 123/2006, art. 18-C).'],
    'MEI sem empregado' => [TaxRegime::Mei, false, false, false, null],
    'MEI não informado' => [TaxRegime::Mei, null, false, true, null],
    'Simples com empregado' => [TaxRegime::SimplesNacional, true, true, false, null],
    'Simples sem empregado' => [TaxRegime::SimplesNacional, false, false, false, null],
    'Simples não informado' => [TaxRegime::SimplesNacional, null, false, true, null],
    'lucro presumido, não informado' => [TaxRegime::PresumedProfit, null, true, false, null],
    'lucro real, sem empregado declarado' => [TaxRegime::RealProfit, false, true, false, null],
    'regime não informado' => [null, null, true, false, null],
]);
