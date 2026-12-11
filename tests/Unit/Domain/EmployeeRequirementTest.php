<?php

use App\Domain\Extraction\DraftChecks;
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

it('flags "no employee" as incoherent with dedicated labor for the other regimes', function (?TaxRegime $regime, ?bool $hasEmployee, bool $dedicated, bool $flagged) {
    $message = EmployeeRequirement::incoherence($regime, $hasEmployee, $dedicated);

    expect($message === null)->toBe(! $flagged);

    if ($flagged) {
        expect($message)->toStartWith('Dado incoerente com dedicação exclusiva de mão de obra: confira.');
    }
})->with([
    'presumido, não, dedicação exclusiva' => [TaxRegime::PresumedProfit, false, true, true],
    'real, não, dedicação exclusiva' => [TaxRegime::RealProfit, false, true, true],
    'regime não informado, não' => [null, false, true, true],
    'real, sim' => [TaxRegime::RealProfit, true, true, false],
    'real, não informado' => [TaxRegime::RealProfit, null, true, false],
    'real, não, sem dedicação exclusiva' => [TaxRegime::RealProfit, false, false, false],
    'MEI, não (outra regra: não se aplica)' => [TaxRegime::Mei, false, true, false],
    'Simples, não' => [TaxRegime::SimplesNacional, false, true, false],
]);

it('shows the incoherence on the draft before the review', function () {
    $alerts = DraftChecks::alerts(['contractor_tax_regime' => 'lucro_real', 'has_employee' => 'false', 'category' => 'servico_dedicacao_exclusiva']);

    expect(array_map(fn ($a) => [$a->code, $a->level->value], $alerts))->toBe([['has_employee_incoherent', 'atencao']])
        ->and(DraftChecks::alerts(['contractor_tax_regime' => 'lucro_real', 'has_employee' => 'false', 'category' => 'servico']))->toBe([])
        ->and(DraftChecks::alerts(['contractor_tax_regime' => 'mei', 'has_employee' => 'false', 'category' => 'servico_dedicacao_exclusiva']))->toBe([]);
});
