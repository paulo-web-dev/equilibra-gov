<?php

use App\Enums\TaxRegime;
use App\Models\Contract;
use App\Models\Supplier;
use App\Services\Contracts\ContractAnalyzer;
use Database\Seeders\TaxParameterSeeder;

/*
| Legal parameters of the report, checked against the sources on 2026-12-11:
| Acórdão 3.290/2026-TCU-Plenário (R$ 500 mil; 80 h × R$ 173,88) and
| EC 141/2026, art. 9º (amendment until 16/10/2027).
*/

it('keeps the instruction cost equal to hours × hourly cost', function () {
    $report = config('equilibra.report');

    expect(bcmul($report['instruction_hours'], $report['instruction_hourly_cost'], 2))->toBe($report['instruction_cost'])
        ->and($report['instruction_cost'])->toBe('13910.40')
        ->and($report['priority_balance_threshold'])->toBe('500000.00')
        ->and($report['labor_amendment_deadline'])->toBe('2027-10-16');
});

it('records when each source was checked', function () {
    $report = config('equilibra.report');

    expect($report['priority_source_verified_on'])->toBe('2026-12-11')
        ->and($report['labor_amendment_source_verified_on'])->toBe('2026-12-11');
});

it('shows the checked sources in the report premises', function () {
    $this->seed(TaxParameterSeeder::class);
    actingAsTenantUser();
    $contract = Contract::factory()->dedicatedLabor()
        ->for(Supplier::factory()->regime(TaxRegime::RealProfit))
        ->create(['proposal_date' => '2024-06-10', 'ends_on' => '2027-06-30', 'iss_rate' => '5', 'materials_share' => '10', 'labor_share' => '75', 'cct_weekly_hours' => '44', 'cct_monthly_divisor' => '220']);
    app(ContractAnalyzer::class)->run($contract);

    $sources = $this->getJson("/api/contracts/{$contract->id}/report")->json('data.premises.sources');

    expect($sources)->toContain('Critério de priorização: Acórdão 3.290/2026-TCU-Plenário (saldo abaixo de R$ 500.000,00 = prioridade baixa; custo estimado de instrução de R$ 13.910,40 por processo, 80 h × R$ 173,88; fonte conferida em 11/12/2026).')
        ->and(collect($sources)->first(fn ($s) => str_starts_with($s, 'Jornada:')))->toContain('Aditivo: EC 141/2026, art. 9º (até 16/10/2027; fonte conferida em 11/12/2026).');
});
