<?php

use App\Domain\Extraction\ContractExtractor;
use App\Enums\TaxRegime;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Reports\ContractReportBuilder;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| Point-by-point report of a contract (JSON and PDF), from the latest
| analysis. The reference case is the cleaning contract of the Acórdão
| 3.290/2026 (lucro real, 10% materials, 75% labor, ISS 5%, R$ 1 mi).
*/

beforeEach(function () {
    $this->seed(TaxParameterSeeder::class);
    $this->user = actingAsTenantUser(Tenant::factory()->create(['legal_name' => 'Prefeitura Municipal de Teste']));
});

/**
 * A reviewed contract with its analysis (reference cleaning case unless
 * overridden): 12 months of 2027 at R$ 83.333,33 = R$ 999.999,96 of balance.
 */
function analyzedContract(array $overrides = [], ?TaxRegime $regime = TaxRegime::RealProfit): Contract
{
    $contract = Contract::factory()->dedicatedLabor()->for(Supplier::factory()->regime($regime))->create([
        'number' => '015/2024',
        'object' => 'Serviços contínuos de limpeza e conservação',
        'total_value' => '3000000.00',
        'monthly_value' => '83333.33',
        'signed_on' => '2024-12-20',
        'starts_on' => '2025-01-01',
        'ends_on' => '2027-12-31',
        'proposal_date' => '2024-06-10',
        'iss_rate' => '5.0000',
        'materials_share' => '10.0000',
        'labor_share' => '75.0000',
        'cct_weekly_hours' => '44.00',
        'cct_monthly_divisor' => '220.00',
        ...$overrides,
    ]);

    app(ContractAnalyzer::class)->run($contract);

    return $contract;
}

describe('JSON', function () {
    it('builds every section from the latest analysis (reference cleaning case)', function () {
        $contract = analyzedContract();

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->assertOk()->json('data');

        expect(array_keys($report))->toBe(['meta', 'header', 'summary', 'contractor_view', 'base', 'reviewed_data', 'tax_reform', 'workweek', 'recommendation', 'premises', 'disclaimer', 'responsible'])
            // (a) header
            ->and($report['header']['public_body']['name'])->toBe('Prefeitura Municipal de Teste')
            ->and($report['header']['contract']['number'])->toBe('015/2024')
            ->and($report['header']['supplier']['tax_regime_label'])->toBe('Lucro real')
            ->and($report['header']['registry']['consulted'])->toBeFalse()
            // (b) summary
            ->and($report['summary']['who'])->toBe('Prefeitura Municipal de Teste deve reduzir o valor de ofício (LC 214/2025, art. 375), assegurada a manifestação da contratada.')
            ->and($report['summary']['impact'])->toBe('Reforma tributária (2027, cenário Senado): −3,5216% (−R$ 35.216,36) sobre o saldo estimado a partir de 01/01/2027 de R$ 999.999,96; cenário TCU: −3,5904% (−R$ 35.903,60). Jornada 6x1 (etapa de 42h): +3,57% do preço no regime atual.')
            ->and($report['summary']['deadline'])->toEndWith('Jornada: aditivo de repactuação até 16/10/2027 (EC 141/2026, art. 9º).')
            // base: balance from 01/01/2027, estimated by the monthly value
            ->and($report['base'])->toMatchArray(['amount' => '999999.96', 'method' => 'estimado_valor_mensal', 'estimated' => true, 'from' => '2027-01-01', 'calculation' => 'Valor mensal R$ 83.333,33 × 12 meses (01/01/2027 a 31/12/2027) = R$ 999.999,96.', 'alert' => null, 'reference_only' => false])
            // (c) reviewed data: typed by the user; empty BDI fields left out
            ->and(collect($report['reviewed_data'])->pluck('field'))->not->toContain('cprb_rate')->not->toContain('bdi_rate')
            ->and(collect($report['reviewed_data'])->where('missing_for_analysis', true))->toBeEmpty()
            ->and(collect($report['reviewed_data'])->firstWhere('field', 'materials_share'))->toMatchArray(['display' => '10,00%', 'source' => 'usuario', 'source_detail' => 'Cadastro do contrato'])
            ->and(collect($report['reviewed_data'])->firstWhere('field', 'cct_weekly_hours')['display'])->toBe('44h')
            // (d) tax reform side by side
            ->and($report['tax_reform']['years'][0]['year'])->toBe(2027)
            ->and($report['tax_reform']['years'][0]['scenarios']['principal']['tax_variation']['percent'])->toBe('-3.5216')
            ->and($report['tax_reform']['years'][0]['scenarios']['alternativo']['tax_variation']['percent'])->toBe('-3.5904')
            ->and($report['tax_reform']['years'][0]['scenarios']['principal']['combined']['amount'])->toBe('-753.56')
            ->and($report['tax_reform']['years'][0]['scenarios']['principal']['memory'])->not->toBeEmpty()
            // (e) 6x1: both stages
            ->and(array_column($report['workweek']['stages'], 'new_weekly_hours'))->toBe(['42.00', '40.00'])
            ->and(array_column($report['workweek']['stages'], 'price_share_increase_percent'))->toBe(['3.5714', '7.5000'])
            // 42h from 16/12/2026 (16/31 of December + 12 months); 40h from 16/12/2027 (16/31)
            ->and(array_column(array_column($report['workweek']['stages'], 'balance'), 'amount'))->toBe(['1043010.71', '43010.75'])
            ->and(array_column($report['workweek']['stages'], 'cost_increase'))->toBe(['37250.38', '3225.81'])
            // the combined line uses the tax base (from 01/01/2027): the note reconciles both amounts
            ->and($report['workweek']['tax_base_reconciliation'])->toMatchArray([
                'from' => '2026-12-16', 'tax_base' => '999999.96', 'tax_base_increase' => '35714.28',
                'stage_increase' => '37250.38', 'difference' => '1536.10',
            ])
            ->and($report['workweek']['tax_base_reconciliation']['text'])->toContain('A diferença, R$ 1.536,10, é a mão de obra de 16/12/2026 a 31/12/2026, anterior à CBS')
            ->and($report['workweek']['amendment_deadline'])->toBe('2027-10-16')
            // (f) recommendation
            ->and($report['recommendation'])->toMatchArray(['category' => 'reduzir_de_oficio', 'actor' => 'orgao_de_oficio', 'priority' => 'prioritario'])
            // (g) premises and sources
            ->and($report['premises']['sources'][0])->toStartWith('LC 214/2025, arts. 373 a 377')
            ->and($report['premises']['sources'])->toContain('PIS/Cofins em 2026: cumulativo 0,65% + 3,00% (Lei 9.718/1998); não cumulativo 1,65% + 7,60% (Leis 10.637/2002 e 10.833/2003).')
            // (h) disclaimer
            ->and($report['disclaimer'])->toContain('Não substitui a análise jurídica')
            ->and($report['responsible'])->toBe(['name' => null, 'role' => null, 'date' => null])
            // dated checklist
            ->and($report['recommendation']['next_steps'][0])->toBe(['action' => 'Requisitar à contratada os documentos listados na recomendação.', 'due' => '2026-12-31', 'when' => 'até 31/12/2026 (recomendado)', 'nature' => 'recomendado', 'nature_label' => 'Recomendado (não é prazo legal)'])
            ->and(array_column($report['recommendation']['next_steps'], 'due'))->toContain('2027-01-01', '2026-12-16', '2027-12-16', '2027-10-16', '2027-12-31');
    });

    it('uses only the latest run', function () {
        $contract = analyzedContract();
        $contract->update(['materials_share' => '100.0000']);
        $contract->supplier->update(['tax_regime' => TaxRegime::PresumedProfit]);
        app(ContractAnalyzer::class)->run($contract->refresh());

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->json('data');

        expect($report['tax_reform']['years'][0]['scenarios']['principal']['tax_variation']['percent'])->toBe('-4.4912')
            ->and($report['meta']['analysis']['run_uuid'])->toBe($contract->analyses()->latest('id')->value('run_uuid'));
    });

    it('recommends by the regime and the break-even point, end to end', function (TaxRegime $regime, string $materials, ?string $proposal, string $category, string $percent) {
        $contract = analyzedContract(['materials_share' => $materials, 'proposal_date' => $proposal], $regime);

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->json('data');

        expect($report['recommendation']['category'])->toBe($category)
            ->and($report['tax_reform']['years'][0]['scenarios']['principal']['tax_variation']['percent'])->toBe($percent);
    })->with([
        'presumido, 10% (abaixo de 35,3%)' => [TaxRegime::PresumedProfit, '10.0000', '2024-06-10', 'aguardar_pedido', '1.7562'],
        'presumido, 100% (acima de 35,3%)' => [TaxRegime::PresumedProfit, '100.0000', '2024-06-10', 'reduzir_de_oficio', '-4.4912'],
        'lucro real, 10%' => [TaxRegime::RealProfit, '10.0000', '2024-06-10', 'reduzir_de_oficio', '-3.5216'],
        'proposta posterior a 16/01/2025' => [TaxRegime::RealProfit, '10.0000', '2025-02-03', 'sem_efeito', '-3.5216'],
    ]);

    it('MEI with an employee: no tax effect, 6x1 computed for one employee', function () {
        $contract = analyzedContract(['total_value' => '108000.00', 'monthly_value' => '3000.00', 'balance_value' => '39000.00', 'balance_reference_date' => '2027-01-01', 'labor_share' => '80.0000', 'has_employee' => true], TaxRegime::Mei);

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->json('data');

        expect($report['recommendation'])->toMatchArray(['category' => 'sem_efeito', 'actor' => 'ninguem'])
            ->and($report['tax_reform']['years'][0]['scenarios']['principal']['calculable'])->toBeFalse()
            ->and($report['workweek']['not_applicable'])->toBeNull()
            ->and($report['workweek']['notes'])->toContain('Contratada MEI com empregado na execução: cálculo para 1 empregado, o máximo que o MEI pode contratar (LC 123/2006, art. 18-C).')
            // 42h stage from 16/12/2026: R$ 39.000,00 + 16/31 × R$ 3.000,00 = R$ 40.548,39; × 80% ÷ 21
            ->and($report['workweek']['stages'][0]['balance']['amount'])->toBe('40548.39')
            ->and($report['workweek']['stages'][0]['cost_increase'])->toBe('1544.70')
            // no combined line (MEI is not calculated): nothing to reconcile
            ->and($report['workweek']['tax_base_reconciliation'])->toBeNull()
            ->and($report['summary']['impact'])->toEndWith('Jornada 6x1 (etapa de 42h): +3,81% do preço no regime atual.')
            ->and(collect($report['reviewed_data'])->firstWhere('field', 'has_employee')['display'])->toBe('Sim');
    });

    it('MEI or Simples without an employee informed: the workweek does not apply and the proof is asked for', function (TaxRegime $regime, ?bool $hasEmployee, string $why) {
        $contract = analyzedContract(['monthly_value' => '3000.00', 'labor_share' => '80.0000', 'has_employee' => $hasEmployee], $regime);

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->json('data');
        $documents = $report['recommendation']['documents'];

        expect($report['workweek']['stages'])->toBe([])
            ->and($report['workweek']['not_applicable'])->toStartWith('Jornada não se aplica sem empregado.')->toContain($why)
            ->and($report['summary']['impact'])->toEndWith('Jornada 6x1: não se aplica sem empregado.')
            ->and(collect($documents)->filter(fn ($d) => str_contains($d, 'eSocial ou no CAGED'))->count())->toBe(1)
            ->and(collect($documents)->contains(fn ($d) => str_contains($d, 'nova jornada')))->toBeFalse()
            ->and(collect($report['recommendation']['next_steps'])->pluck('action')->implode(' '))
            ->toContain('comprovação de empregado na execução')->not->toContain('Formalizar o termo aditivo de repactuação da jornada')
            // "Não informado" is listed as missing for the analysis; "não" is an answer.
            ->and(collect($report['reviewed_data'])->firstWhere('field', 'has_employee')['missing_for_analysis'] ?? false)->toBe($hasEmployee === null);

        // The analysis records why the workweek was left out (no combined line).
        $latest = $contract->analyses()->latest('id')->first();
        expect($latest->inputs['workweek_not_applicable'])->toContain($why)
            ->and($latest->result['combined']['amount'] ?? null)->toBeNull();

        $this->get("/api/contracts/{$contract->id}/report?format=pdf")->assertOk();
    })->with([
        'MEI, não informado' => [TaxRegime::Mei, null, 'Contratada MEI, e o contrato não informa se há empregado'],
        'MEI, sem empregado' => [TaxRegime::Mei, false, 'Contratada MEI sem empregado na execução'],
        'Simples, não informado' => [TaxRegime::SimplesNacional, null, 'Contratada do Simples Nacional, e o contrato não informa'],
        'Simples, sem empregado' => [TaxRegime::SimplesNacional, false, 'Contratada do Simples Nacional sem empregado'],
    ]);

    it('Simples with an employee and the other regimes keep the workweek calculation', function (TaxRegime $regime, ?bool $hasEmployee) {
        $contract = analyzedContract(['monthly_value' => '3000.00', 'labor_share' => '80.0000', 'has_employee' => $hasEmployee], $regime);

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->json('data');

        expect($report['workweek']['not_applicable'])->toBeNull()
            ->and($report['workweek']['stages'][0]['applies'])->toBeTrue()
            ->and($report['workweek']['notes'])->not->toContain('Contratada MEI com empregado na execução: cálculo para 1 empregado, o máximo que o MEI pode contratar (LC 123/2006, art. 18-C).');
    })->with([
        'Simples com empregado' => [TaxRegime::SimplesNacional, true],
        'lucro real, não informado' => [TaxRegime::RealProfit, null],
        'lucro presumido, sem empregado' => [TaxRegime::PresumedProfit, false],
    ]);

    it('keeps the workweek for lucro presumido / real with "no employee", with an incoherence alert', function (TaxRegime $regime) {
        $contract = analyzedContract(['has_employee' => false], $regime);

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->json('data');
        $alert = 'Dado incoerente com dedicação exclusiva de mão de obra: confira.';

        expect($report['workweek']['not_applicable'])->toBeNull()
            ->and($report['workweek']['stages'][0]['applies'])->toBeTrue()
            ->and($report['workweek']['alerts'][0])->toMatchArray(['code' => 'has_employee_incoherent', 'level' => 'atencao'])
            ->and($report['workweek']['alerts'][0]['message'])->toStartWith($alert)
            ->and(collect($report['recommendation']['notes'])->contains(fn ($n) => str_starts_with($n, $alert)))->toBeTrue();

        $this->get("/api/contracts/{$contract->id}/report?format=pdf")->assertOk();

        // Not informed (or "yes"): no alert.
        $contract->update(['has_employee' => null]);
        expect($this->getJson("/api/contracts/{$contract->id}/report")->json('data.workweek.alerts'))->toBe([]);
    })->with([
        'lucro presumido' => [TaxRegime::PresumedProfit],
        'lucro real' => [TaxRegime::RealProfit],
    ]);

    it('names only the workweek stages in force during the term', function () {
        // Ends on 15/01/2027: only the 42h stage (16/12/2026) falls in the term.
        $short = analyzedContract(['starts_on' => '2026-01-16', 'ends_on' => '2027-01-15', 'monthly_value' => '3000.00', 'total_value' => '36000.00', 'labor_share' => '80.0000']);
        $long = analyzedContract(['number' => 'LONGO/2026', 'starts_on' => '2026-01-01', 'ends_on' => '2028-06-30', 'monthly_value' => '3000.00', 'total_value' => '90000.00', 'labor_share' => '80.0000']);

        $text = fn ($c) => collect($this->getJson("/api/contracts/{$c->id}/report")->json('data.recommendation'))->only(['steps', 'documents'])->flatten()->implode(' ');

        expect($text($short))->toContain('até 16/10/2027 (EC 141/2026, art. 9º), para a etapa de 42h.')
            ->toContain('com a nova jornada (42h), mantida')
            ->not->toContain('40h')
            ->and($text($long))->toContain('uma vez para a etapa de 42h e outra para a de 40h.')
            ->toContain('com a nova jornada (42h e 40h), mantida');
    });

    it('missing data: names what is missing', function () {
        $contract = analyzedContract(['materials_share' => null, 'iss_rate' => null, 'labor_share' => null]);

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->json('data');

        expect($report['recommendation']['category'])->toBe('faltam_dados')
            ->and($report['summary']['who'])->toBe('Ainda não é possível dizer quem age: faltam 2 dados.')
            ->and($report['recommendation']['documents'])->toContain('Planilha de custos com a parcela de mão de obra no preço.')
            ->and($report['recommendation']['rationale'])->toContain('Falta: Alíquota do ISS (iss_rate).')
            ->and($report['workweek'])->toBeNull();
    });

    it('flags low priority below R$ 500 mil of balance', function () {
        $contract = analyzedContract(['balance_value' => '300000.00']);

        $report = $this->getJson("/api/contracts/{$contract->id}/report")->json('data');

        expect($report['recommendation']['priority'])->toBe('baixa')
            ->and($report['recommendation']['priority_reason'])->toContain('saldo a executar a partir de 01/01/2027 de R$ 300.000,00, abaixo de R$ 500.000,00')
            ->and($report['recommendation']['priority_reason'])->toContain('(R$ 10.564,91) é menor que o custo');
    });

    it('needs an analysis (draft or never analyzed: 409) and stays inside the tenant (404)', function () {
        $contract = Contract::factory()->create();
        $this->getJson("/api/contracts/{$contract->id}/report")->assertConflict()->assertJsonPath('message', fn ($m) => str_contains($m, 'ainda não tem análise'));

        $other = Tenant::factory()->create();
        $foreign = app(TenantContext::class)->runAs($other, fn () => analyzedContract());
        $this->getJson("/api/contracts/{$foreign->id}/report")->assertNotFound();
        $this->getJson("/api/contracts/{$foreign->id}/report?format=pdf")->assertNotFound();
    });

    it('rejects an unknown format, in Portuguese', function () {
        $contract = analyzedContract();

        $this->getJson("/api/contracts/{$contract->id}/report?format=docx")
            ->assertUnprocessable()
            ->assertJsonPath('errors.format.0', 'O valor informado em formato é inválido.');
    });
});

describe('PDF', function () {
    it('renders the report as PDF (?format=pdf or Accept: application/pdf)', function () {
        $contract = analyzedContract();

        $response = $this->get("/api/contracts/{$contract->id}/report?format=pdf")->assertOk();

        expect($response->headers->get('Content-Type'))->toBe('application/pdf')
            ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename="relatorio-contrato-0152024.pdf"')
            ->and(substr($response->getContent(), 0, 5))->toBe('%PDF-');

        $this->get("/api/contracts/{$contract->id}/report", ['Accept' => 'application/pdf'])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    });

    it('renders the HTML of every section (MEI and missing data too)', function (array $overrides, ?TaxRegime $regime, array $texts) {
        $contract = analyzedContract($overrides, $regime);
        $report = app(ContractReportBuilder::class)->build($contract);

        $html = view('reports.contract', ['report' => $report])->render();

        // Every text present, in this order.
        $position = 0;

        foreach ($texts as $text) {
            $found = mb_strpos($html, $text, $position);
            expect($found)->not->toBeFalse("\"{$text}\" ausente ou fora de ordem");
            $position = $found;
        }
    })->with([
        'lucro real' => [[], TaxRegime::RealProfit, [
            'Contrato 015/2024', 'Base do reequilíbrio', 'Saldo estimado (valor mensal × meses)', 'Quem age:',
            '1. Recomendação e rito', 'Documentos a pedir à contratada',
            '2. Próximos passos', '☐', 'Até 31/12/2026',
            '3. Impacto da reforma tributária (IBS/CBS)', 'Senado (cenário principal)', 'Comparação — TCU:',
            '4. Fim da escala 6x1', 'Por que a etapa aparece com dois valores:', 'Prazo do aditivo:',
            '5. Dados conferidos',
            'Anexo A — Memória de cálculo, Senado (2027)', 'Anexo B — Memória de cálculo, TCU (2027)', 'Anexo C — Premissas e fontes normativas',
            'Não substitui a análise jurídica', 'Responsável pela análise', 'Nome', 'Cargo', 'Data', 'Assinatura',
        ]],
        'MEI' => [['balance_value' => '39000.00'], TaxRegime::Mei, ['Sem efeito', 'DAS-MEI', 'Impeditivo:', 'Fim da escala 6x1', 'Jornada não se aplica sem empregado.']],
        'faltam dados' => [['materials_share' => null, 'labor_share' => null], TaxRegime::RealProfit, ['Faltam dados', 'Falta: Percentual dos custos diretos', 'Dados conferidos', 'Falta para a análise']],
    ]);

    it('names the public body once, without a second parenthesis', function () {
        Tenant::findOrFail($this->user->tenant_id)->update(['legal_name' => 'Câmara Municipal de Teste (demonstração)']);
        $html = view('reports.contract', ['report' => app(ContractReportBuilder::class)->build(analyzedContract())])->render();

        expect($html)->toContain('Câmara Municipal de Teste (demonstração) · ')
            ->not->toContain('(demonstração) (');
    });
});

describe('drafts from the AI extraction', function () {
    it('shows the origin of every reviewed field (IA + page, Receita)', function () {
        Storage::fake('local');
        BrasilApiFake::answer(BrasilApiFake::company());
        app()->instance(ContractExtractor::class, FakeContractExtractor::with());

        $documentId = $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload()])->assertAccepted()->json('data.id');
        $contractId = ContractDocument::findOrFail($documentId)->contract_id;

        foreach ($this->getJson("/api/contracts/{$contractId}/fields")->json('data') as $field) {
            $this->patchJson("/api/contracts/{$contractId}/fields/{$field['field']}", ['confirm' => true])->assertOk();
        }

        $this->postJson("/api/contracts/{$contractId}/review")->assertOk();

        $report = $this->getJson("/api/contracts/{$contractId}/report")->json('data');
        $number = collect($report['reviewed_data'])->firstWhere('field', 'number');

        expect($number['source'])->toBe('ia')
            ->and($number['page'])->not->toBeNull()
            ->and($report['header']['registry']['consulted'])->toBeTrue()
            ->and($report['header']['registry']['description'])->toContain('Situação cadastral: ATIVA')
            ->and($report['header']['registry']['description'])->toContain('Receita Federal via BrasilAPI');
    });
});

describe('equilibra:relatorio', function () {
    it('prints the summary, writes the PDF and the JSON', function () {
        $contract = analyzedContract();
        $path = storage_path('framework/testing/relatorio-'.uniqid().'.pdf');
        File::ensureDirectoryExists(dirname($path));

        $this->artisan('equilibra:relatorio', ['contrato' => $contract->id, '--pdf' => $path])
            ->expectsOutputToContain('REDUZIR DE OFÍCIO · Prioritário')
            ->expectsOutputToContain('Quem age: Prefeitura Municipal de Teste deve reduzir o valor de ofício')
            ->expectsOutputToContain('6x1 — EC 141/2026 — 2ª etapa (42h → 40h), a partir de 16/12/2027')
            ->expectsOutputToContain("PDF gravado em {$path}")
            ->assertSuccessful();

        expect(substr((string) file_get_contents($path), 0, 5))->toBe('%PDF-');
        File::delete($path);

        Artisan::call('equilibra:relatorio', ['contrato' => $contract->id, '--json' => true]);
        expect(json_decode(Artisan::output(), true)['recommendation']['category'])->toBe('reduzir_de_oficio');
    });

    it('runs a new analysis with --analisar and fails clearly otherwise', function () {
        $contract = Contract::factory()->for(Supplier::factory()->regime(TaxRegime::RealProfit))->create(['iss_rate' => '5', 'materials_share' => '10', 'proposal_date' => '2024-06-10']);

        $this->artisan('equilibra:relatorio', ['contrato' => $contract->id])
            ->expectsOutputToContain('O contrato ainda não tem análise')
            ->assertFailed();

        $this->artisan('equilibra:relatorio', ['contrato' => $contract->id, '--analisar' => true])->assertSuccessful();
        expect($contract->analyses()->count())->toBe(2);

        $this->artisan('equilibra:relatorio', ['contrato' => 999999])->expectsOutputToContain('Contrato não encontrado.')->assertFailed();
    });
});
