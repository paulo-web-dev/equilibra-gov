<?php

use App\Enums\ContractStatus;
use App\Enums\TaxRegime;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Reports\PortfolioReportBuilder;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;

/*
| Portfolio of the public body: every contract, grouped by what to do and
| ordered by the impact in R$ (largest first).
*/

beforeEach(function () {
    $this->seed(TaxParameterSeeder::class);
    $this->user = actingAsTenantUser(Tenant::factory()->create(['legal_name' => 'Câmara Municipal de Teste']));
});

function portfolioContract(string $number, ?TaxRegime $regime, array $overrides = [], bool $analyze = true): Contract
{
    $contract = Contract::factory()->dedicatedLabor()->for(Supplier::factory()->regime($regime))->create([
        'number' => $number,
        'total_value' => '1000000.00',
        // Balance from 01/01/2027 (the rebalancing base).
        'balance_value' => $overrides['total_value'] ?? '1000000.00',
        'starts_on' => '2024-07-01',
        'ends_on' => '2027-06-30',
        'proposal_date' => '2024-06-10',
        'iss_rate' => '5.0000',
        'materials_share' => '10.0000',
        ...$overrides,
    ]);

    if ($analyze) {
        app(ContractAnalyzer::class)->run($contract);
    }

    return $contract;
}

it('groups every contract and orders each group by the impact in R$', function () {
    portfolioContract('R-1', TaxRegime::RealProfit);                                          // −35.216,36
    portfolioContract('R-2', TaxRegime::RealProfit, ['total_value' => '2000000.00']);         // −70.432,72
    portfolioContract('R-3', TaxRegime::RealProfit, ['total_value' => '400000.00']);          // −14.086,54, low priority
    portfolioContract('P-1', TaxRegime::PresumedProfit);                                      // +17.562,45
    portfolioContract('M-1', TaxRegime::Mei, ['total_value' => '108000.00']);                 // no effect
    portfolioContract('A-1', TaxRegime::RealProfit, ['proposal_date' => '2025-03-01']);       // after LC 214: no effect
    portfolioContract('F-1', TaxRegime::RealProfit, ['materials_share' => null]);             // missing data
    portfolioContract('F-2', TaxRegime::RealProfit, analyze: false);                          // never analyzed
    portfolioContract('D-1', null, ['status' => ContractStatus::Draft], analyze: false);      // draft

    app(TenantContext::class)->runAs(Tenant::factory()->create(), fn () => portfolioContract('X-1', TaxRegime::RealProfit));

    $report = $this->getJson('/api/reports/portfolio')->assertOk()->json('data');
    $groups = collect($report['groups'])->keyBy('category');
    $numbers = fn (string $c) => array_column($groups[$c]['contracts'], 'number');

    expect(array_keys($groups->all()))->toBe(['reduzir_de_oficio', 'aguardar_pedido', 'sem_efeito', 'faltam_dados'])
        ->and($report['public_body']['name'])->toBe('Câmara Municipal de Teste')
        ->and($report['totals']['contracts'])->toBe(9)
        ->and($numbers('reduzir_de_oficio'))->toBe(['R-2', 'R-1', 'R-3'])
        ->and($numbers('aguardar_pedido'))->toBe(['P-1'])
        ->and($numbers('sem_efeito'))->toEqualCanonicalizing(['M-1', 'A-1'])
        ->and($numbers('faltam_dados'))->toEqualCanonicalizing(['F-1', 'F-2', 'D-1'])
        ->and($groups['reduzir_de_oficio']['contracts'][0])->toMatchArray(['impact_amount' => '-70432.72', 'impact_percent' => '-3.5216', 'actor' => 'orgao_de_oficio', 'priority' => 'prioritario'])
        ->and($groups['reduzir_de_oficio']['contracts'][2]['priority'])->toBe('baixa')
        ->and($groups['reduzir_de_oficio']['total_impact_amount'])->toBe('-119735.62')
        ->and($report['totals']['reduction_amount'])->toBe('-119735.62')
        ->and($report['totals']['increase_amount'])->toBe('17562.45')
        ->and($groups['aguardar_pedido']['contracts'][0]['actor'])->toBe('contratada_pede')
        // No impact outside the two acting groups; the reference value is kept apart.
        ->and(collect($groups['sem_efeito']['contracts'])->firstWhere('number', 'A-1'))->toMatchArray(['impact_amount' => null, 'reference_percent' => '-3.5216'])
        ->and(collect($groups['faltam_dados']['contracts'])->firstWhere('number', 'D-1')['status'])->toBe('rascunho');
});

it('renders the portfolio as PDF', function () {
    portfolioContract('R-1', TaxRegime::RealProfit);

    $response = $this->get('/api/reports/portfolio?format=pdf')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr($response->getContent(), 0, 5))->toBe('%PDF-');

    $html = view('reports.portfolio', ['report' => app(PortfolioReportBuilder::class)->build(Tenant::findOrFail($this->user->tenant_id))])->render();
    expect($html)->toContain('Reduzir de ofício (1)')->toContain('Aguardar pedido (0)')->toContain('Nenhum contrato neste grupo.');
});

it('works for an empty portfolio and requires authentication', function () {
    $this->getJson('/api/reports/portfolio')->assertOk()->assertJsonPath('data.totals.contracts', 0);

    app('auth')->forgetGuards();
    $this->withHeaders(['Authorization' => ''])->getJson('/api/reports/portfolio')->assertUnauthorized();
});
