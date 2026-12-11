<?php

use App\Domain\Balance\BalanceEstimator;
use App\Domain\Balance\Data\BalanceEstimate;
use App\Domain\Balance\Data\BalanceInput;
use App\Enums\BalanceMethod;

function balance(array $in, ?string $from = null): BalanceEstimate
{
    $in += ['total' => '1200000.00', 'monthly' => '100000.00', 'informed' => null, 'starts' => '2026-01-01', 'ends' => '2027-12-31', 'informed_on' => null];

    return (new BalanceEstimator('2027-01-01'))->estimate(new BalanceInput($in['total'], $in['monthly'], $in['informed'], $in['starts'], $in['ends'], $in['informed_on']), $from);
}

it('uses the informed balance as is on its reference date', function () {
    expect(balance(['informed' => '700000.00', 'informed_on' => '2027-01-01']))->method->toBe(BalanceMethod::Informed)->amount->toBe('700000.00')->alert->toBeNull();
});

it('without the reference date, takes the balance as of 01/01/2027, with an alert', function () {
    $b = balance(['informed' => '700000.00']);

    expect($b->method)->toBe(BalanceMethod::Informed)->and($b->amount)->toBe('700000.00')
        ->and($b->alert)->toStartWith('Data de referência do saldo não informada');
});

it('discounts the execution until 31/12/2026 when the balance is older', function () {
    $b = balance(['informed' => '1500000.00', 'informed_on' => '2026-11-16']);

    // 16/11 to 31/12/2026 = 15/30 + 1 = 1,5 month × R$ 100.000,00.
    expect($b->method)->toBe(BalanceMethod::InformedAdjusted)
        ->and($b->amount)->toBe('1350000.00')
        ->and($b->calculation)->toBe('Saldo a executar informado em 16/11/2026: R$ 1.500.000,00 − execução estimada de 16/11/2026 a 31/12/2026 (valor mensal R$ 100.000,00 × 1,5000 meses = R$ 150.000,00) = R$ 1.350.000,00.');
});

it('adds back the execution when the balance is newer than the date', function () {
    $b = balance(['informed' => '1000000.00', 'informed_on' => '2027-03-01']);

    expect($b->amount)->toBe('1200000.00')
        ->and($b->calculation)->toContain('+ execução estimada de 01/01/2027 a 28/02/2027 (valor mensal R$ 100.000,00 × 2 meses = R$ 200.000,00)');
});

it('never goes below zero', function () {
    expect(balance(['informed' => '50000.00', 'informed_on' => '2026-06-01']))->amount->toBe('0.00');
});

it('estimates by the monthly value, with partial months pro rata', function (string $starts, string $ends, string $amount, string $months) {
    $b = balance(['starts' => $starts, 'ends' => $ends]);

    expect($b->method)->toBe(BalanceMethod::MonthlyEstimate)->and($b->amount)->toBe($amount)->and($b->months)->toBe($months);
})->with([
    'ano inteiro' => ['2026-01-01', '2027-12-31', '1200000.00', '12.0000'],
    'começa depois de 2027' => ['2027-03-10', '2027-06-15', '320967.74', '3.2097'],
    'termina no meio do mês' => ['2026-01-01', '2027-02-14', '150000.00', '1.5000'],
    'um único dia' => ['2026-01-01', '2027-01-01', '3225.81', '0.0323'],
]);

it('falls back to the total value pro rata by days, with an alert', function () {
    $b = balance(['monthly' => null, 'total' => '730000.00']);

    expect($b->method)->toBe(BalanceMethod::ProportionalEstimate)
        ->and($b->amount)->toBe('365000.00')
        ->and($b->alert)->not->toBeNull();
});

it('has nothing to execute when the term ends before the date', function () {
    expect(balance(['ends' => '2026-12-31', 'informed' => '50000.00']))->method->toBe(BalanceMethod::EndedBeforeReform)->amount->toBe('0.00')
        ->and(balance(['ends' => '2027-12-01'], '2027-12-16'))->method->toBe(BalanceMethod::EndedBeforeReform);
});

it('uses the total value, with an alert, when the term has no end', function () {
    expect(balance(['ends' => null]))->method->toBe(BalanceMethod::TotalValue)->amount->toBe('1200000.00')->alert->not->toBeNull()
        ->and(balance(['ends' => null, 'informed' => '10.00']))->method->toBe(BalanceMethod::Informed);
});

it('reduces the informed balance by days for a later date (workweek stage)', function () {
    $b = balance(['informed' => '365000.00', 'monthly' => null], '2027-12-16');

    expect($b->method)->toBe(BalanceMethod::InformedAdjusted)->and($b->amount)->toBe('16000.00');
});
