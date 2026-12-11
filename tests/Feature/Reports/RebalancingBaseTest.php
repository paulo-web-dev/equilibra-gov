<?php

use App\Enums\TaxRegime;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Services\Contracts\ContractAnalyzer;
use Database\Seeders\TaxParameterSeeder;

/*
| The rebalancing base is the balance executed from 01/01/2027 (start of the
| CBS), not the total value: informed, estimated by the monthly value or by
| the total value pro rata by days; a contract that ends before 2027 has no
| effect. The priority criterion (R$ 500 mil) uses this balance.
*/

beforeEach(function () {
    $this->seed(TaxParameterSeeder::class);
    actingAsTenantUser(Tenant::factory()->create(['legal_name' => 'Prefeitura Municipal de Teste']));
});

/** Lucro real, 10% materials, ISS 5%: −3,5216% (Senado). No labor unless overridden. */
function baseCase(array $overrides): array
{
    $contract = Contract::factory()->for(Supplier::factory()->regime(TaxRegime::RealProfit))->create([
        'total_value' => '1440000.00',
        'monthly_value' => '40000.00',
        'balance_value' => null,
        'starts_on' => '2025-01-01',
        'ends_on' => '2027-12-31',
        'proposal_date' => '2024-06-10',
        'iss_rate' => '5.0000',
        'materials_share' => '10.0000',
        'labor_share' => null,
        ...$overrides,
    ]);

    app(ContractAnalyzer::class)->run($contract);

    return test()->getJson("/api/contracts/{$contract->id}/report")->assertOk()->json('data');
}

it('1. uses the informed balance as is on 01/01/2027', function () {
    $report = baseCase(['balance_value' => '600000.00', 'balance_reference_date' => '2027-01-01']);

    expect($report['base'])->toMatchArray(['amount' => '600000.00', 'method' => 'saldo_informado', 'estimated' => false, 'alert' => null])
        ->and($report['base']['calculation'])->toBe('Saldo a executar informado em 01/01/2027: R$ 600.000,00.')
        ->and($report['tax_reform']['base_value'])->toBe('600000.00')
        ->and($report['tax_reform']['years'][0]['scenarios']['principal']['tax_variation']['amount'])->toBe('-21129.82')
        ->and($report['summary']['impact'])->toContain('sobre o saldo a executar a partir de 01/01/2027 de R$ 600.000,00')
        ->and($report['recommendation']['priority'])->toBe('prioritario');
});

it('1b. discounts the execution until 31/12/2026 from an older balance, showing the calculation', function () {
    $report = baseCase(['balance_value' => '600000.00', 'balance_reference_date' => '2026-11-01']);

    expect($report['base'])->toMatchArray(['amount' => '520000.00', 'method' => 'saldo_informado_ajustado', 'estimated' => true, 'alert' => null])
        ->and($report['base']['calculation'])->toBe('Saldo a executar informado em 01/11/2026: R$ 600.000,00 − execução estimada de 01/11/2026 a 31/12/2026 (valor mensal R$ 40.000,00 × 2 meses = R$ 80.000,00) = R$ 520.000,00.');
});

it('1c. asks for the reference date of the balance', function () {
    $report = baseCase(['balance_value' => '600000.00']);

    expect($report['base']['alert'])->toStartWith('Data de referência do saldo não informada')
        ->and($report['recommendation']['notes'])->toContain($report['base']['alert']);
});

it('2. estimates by the monthly value × months from 01/2027 (and prioritizes by it)', function () {
    $report = baseCase([]);

    // Total value R$ 1,44 mi is above R$ 500 mil, but the balance from 2027 is not.
    expect($report['base'])->toMatchArray([
        'amount' => '480000.00',
        'method' => 'estimado_valor_mensal',
        'method_label' => 'Saldo estimado (valor mensal × meses)',
        'estimated' => true,
        'months' => '12.0000',
        'calculation' => 'Valor mensal R$ 40.000,00 × 12 meses (01/01/2027 a 31/12/2027) = R$ 480.000,00.',
        'alert' => null,
    ])
        ->and($report['summary']['impact'])->toContain('sobre o saldo estimado a partir de 01/01/2027 de R$ 480.000,00')
        ->and($report['recommendation']['priority'])->toBe('baixa')
        ->and($report['recommendation']['priority_reason'])->toContain('saldo estimado a partir de 01/01/2027 de R$ 480.000,00, abaixo de R$ 500.000,00');
});

it('2b. counts partial months pro rata by days', function () {
    $report = baseCase(['ends_on' => '2027-06-15']);

    expect($report['base']['amount'])->toBe('220000.00')
        ->and($report['base']['calculation'])->toBe('Valor mensal R$ 40.000,00 × 5,5000 meses (01/01/2027 a 15/06/2027) = R$ 220.000,00.');
});

it('3. without the monthly value, takes the total value pro rata by days, with an alert', function () {
    $report = baseCase(['monthly_value' => null, 'total_value' => '2000000.00', 'starts_on' => '2026-01-01']);

    expect($report['base'])->toMatchArray(['amount' => '1000000.00', 'method' => 'estimado_proporcional', 'estimated' => true, 'days' => 365, 'total_days' => 730])
        ->and($report['base']['calculation'])->toBe('Valor global R$ 2.000.000,00 × (365 dias de 01/01/2027 a 31/12/2027 ÷ 730 dias de vigência, de 01/01/2026 a 31/12/2027) = R$ 1.000.000,00.')
        ->and($report['base']['alert'])->toStartWith('Sem valor mensal nem saldo a executar')
        ->and($report['recommendation']['notes'])->toContain($report['base']['alert'])
        ->and($report['tax_reform']['years'][0]['scenarios']['principal']['tax_variation']['amount'])->toBe('-35216.36');
});

it('4. a contract that ends before 2027 has no effect (ended before the CBS)', function () {
    $report = baseCase(['ends_on' => '2026-12-31', 'balance_value' => '50000.00', 'labor_share' => '75.0000', 'cct_weekly_hours' => '44.00', 'cct_monthly_divisor' => '220.00']);

    expect($report['base'])->toMatchArray(['amount' => '0.00', 'method' => 'encerrado_antes_da_cbs', 'reference_only' => true])
        ->and($report['recommendation'])->toMatchArray(['category' => 'sem_efeito', 'actor' => 'ninguem', 'priority' => null])
        ->and($report['workweek']['stages'][0]['balance']['calculation'])->toContain('16/12/2026')
        ->and($report['summary']['who'])->toBe('Ninguém precisa agir: o contrato termina em 31/12/2026, antes do início da CBS (01/01/2027).')
        ->and($report['summary']['impact'])->toStartWith('Sem efeito: não há saldo a executar a partir de 01/01/2027 (R$ 0,00).')
        // 6x1 stages counted from 01/01/2027: nothing left to execute.
        // The 42h stage still applies from 16 to 31/12/2026 (labor is not cut at 01/01/2027).
        ->and(array_column($report['workweek']['stages'], 'applies'))->toBe([true, false])
        ->and(array_column($report['recommendation']['next_steps'], 'due'))->toBe([null, '2026-12-31', '2026-12-16', '2027-10-16']);
});
