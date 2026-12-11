<?php

use App\Domain\Balance\BalanceEstimator;
use App\Domain\Balance\Data\BalanceEstimate;
use App\Domain\Balance\Data\BalanceInput;
use App\Enums\BalanceMethod;

function balance(array $in, ?string $from = null): BalanceEstimate
{
    $in += ['total' => '1200000.00', 'monthly' => '100000.00', 'informed' => null, 'starts' => '2026-01-01', 'ends' => '2027-12-31'];

    return (new BalanceEstimator('2027-01-01'))->estimate(new BalanceInput($in['total'], $in['monthly'], $in['informed'], $in['starts'], $in['ends']), $from);
}

it('prefers the informed balance at the start of the CBS', function () {
    expect(balance(['informed' => '700000.00']))->method->toBe(BalanceMethod::Informed)->amount->toBe('700000.00');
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

    expect($b->method)->toBe(BalanceMethod::ProportionalEstimate)->and($b->amount)->toBe('16000.00');
});
