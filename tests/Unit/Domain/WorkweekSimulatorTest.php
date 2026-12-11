<?php

use App\Domain\Workweek\Data\WorkweekInput;
use App\Domain\Workweek\Exceptions\InvalidWorkweekInput;
use Tests\Support\RebalancingFixtures as F;

function workweekInput(array $overrides = []): WorkweekInput
{
    return new WorkweekInput(...array_merge([
        'laborCost' => '10000.00',
        'cctWeeklyHours' => '44',
        'cctMonthlyDivisor' => '220',
        'referenceDate' => '2027-01-01',
    ], $overrides));
}

it('applies 44h → 42h from 16/12/2026: +4,7619% of hours (44/42)', function () {
    $r = F::workweek()->simulate(workweekInput());

    expect($r->previousWeeklyHours)->toBe('44.00')
        ->and($r->newWeeklyHours)->toBe('42.00')
        ->and($r->hoursFactor)->toBe('1.047619')
        ->and($r->hoursVariationPercent)->toBe('4.7619')
        ->and($r->newMonthlyDivisor)->toBe('210.0000')
        ->and($r->laborCostAfter)->toBe('10476.19')
        ->and($r->costIncrease)->toBe('476.19')
        ->and($r->hasImpact())->toBeTrue();
});

it('uses the legal limit in force on the reference date', function (string $date, string $cct, string $newHours, string $variation) {
    $r = F::workweek()->simulate(workweekInput(['referenceDate' => $date, 'cctWeeklyHours' => $cct, 'cctMonthlyDivisor' => bcmul($cct, '5')]));

    expect($r->newWeeklyHours)->toBe($newHours)
        ->and($r->hoursVariationPercent)->toBe($variation);
})->with([
    'day before 1st stage' => ['2026-12-15', '44', '44.00', '0.0000'],
    'first day of 1st stage' => ['2026-12-16', '44', '42.00', '4.7619'],
    'day before 2nd stage' => ['2027-12-15', '44', '42.00', '4.7619'],
    'first day of 2nd stage, from 44h' => ['2027-12-16', '44', '40.00', '10.0000'],
    'first day of 2nd stage, from 42h' => ['2027-12-16', '42', '40.00', '5.0000'],
    'CCT already at 40h' => ['2028-01-01', '40', '40.00', '0.0000'],
    'CCT at 36h' => ['2028-01-01', '36', '36.00', '0.0000'],
]);

it('keeps the CCT divisor proportional to the new workweek (no salary reduction)', function () {
    // CCT with a non-standard divisor: 44h / 200h.
    $r = F::workweek()->simulate(workweekInput(['cctMonthlyDivisor' => '200']));

    expect($r->newMonthlyDivisor)->toBe('190.9091')
        // Hourly wage rises by the same factor: 200 / 190,9091 = 44/42.
        ->and($r->hoursFactor)->toBe('1.047619');
});

it('reports no impact when the CCT workweek is already within the new limit', function () {
    $r = F::workweek()->simulate(workweekInput(['cctWeeklyHours' => '40', 'cctMonthlyDivisor' => '200']));

    expect($r->hasImpact())->toBeFalse()
        ->and($r->costIncrease)->toBe('0.00')
        ->and(collect($r->alerts)->pluck('code')->all())->toContain('no_workweek_impact');
});

it('rounds money to cents', function () {
    // 1.000,01 × 44/42 = 1.047,629... → 1.047,63
    $r = F::workweek()->simulate(workweekInput(['laborCost' => '1000.01']));

    expect($r->laborCostAfter)->toBe('1047.63')
        ->and($r->costIncrease)->toBe('47.62');
});

it('explains the steps and cites EC 141/2026', function () {
    $memory = implode("\n", F::workweek()->simulate(workweekInput())->memory);

    expect($memory)->toContain('EC 141/2026')
        ->toContain('44')
        ->toContain('42')
        ->toContain('210')
        ->toContain('4,7619%')
        ->toContain('sem redução salarial');
});

it('rejects invalid inputs', function (array $overrides) {
    workweekInput($overrides);
})->throws(InvalidWorkweekInput::class)->with([
    [['laborCost' => '-1']],
    [['laborCost' => 'abc']],
    [['cctWeeklyHours' => '45']],
    [['cctWeeklyHours' => '0']],
    [['cctMonthlyDivisor' => '0']],
    [['referenceDate' => '2027-13-01']],
]);
