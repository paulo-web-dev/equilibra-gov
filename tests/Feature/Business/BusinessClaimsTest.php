<?php

use App\Enums\AuditAction;
use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use App\Models\AuditLog;
use App\Models\ContractorClaim;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Company\CompanyDashboardMetrics;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

/*
| Business module: the contractor's verdict, the dashboard, the request
| (art. 376) and the reply to the reduction (art. 375) — texts, DOCX/PDF,
| follow-up and deadlines — and the permissions of each profile.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-12 10:00:00');
    $this->seed(TaxParameterSeeder::class);

    $this->company = Tenant::factory()->company()->create();
    $this->manager = User::factory()->manager()->for($this->company)->create();
    $this->reader = User::factory()->reader()->for($this->company)->create();
    $this->increase = businessIncreaseContract($this->company);
    $this->reduction = businessReductionContract($this->company);
});

afterEach(fn () => Carbon::setTestNow());

function claimsOf(Tenant $tenant)
{
    return app(TenantContext::class)->runAs($tenant, fn () => ContractorClaim::query()->get());
}

it('shows the verdict from the contractor\'s side on the dashboard and on the contract', function () {
    signIn($this->manager);

    $this->get('/')->assertOk()
        ->assertSee('Valor a pleitear')
        ->assertSee('Valor em risco de redução')
        ->assertSee('Prefeitura Municipal de Vale Verde')
        ->assertSee('Câmara Municipal de Lago Claro')
        ->assertDontSee('Economia potencial');

    $this->get("/contratos/{$this->increase->id}")->assertOk()
        ->assertSee('Você tem direito a pedir aumento')
        ->assertSee('Gerar o pedido de reequilíbrio')
        ->assertSee("/contratos/{$this->increase->id}/pleito/pedido", false);

    $this->get("/contratos/{$this->reduction->id}")->assertOk()
        ->assertSee('O órgão pode reduzir o preço de ofício: prepare-se')
        ->assertSee('Preparar a manifestação');

    $this->get('/contratos?veredito=aguardar_pedido')->assertOk()->assertSee('Direito a pedir aumento')->assertSee('Órgão contratante');
});

it('computes the dashboard KPIs from the analyses (amount to ask and amount at risk)', function () {
    $metrics = app(TenantContext::class)->runAs($this->company, fn () => app(CompanyDashboardMetrics::class)->build($this->company));

    expect($metrics['kpis']['contracts'])->toBe(2)
        ->and($metrics['kpis']['to_request_count'])->toBe(1)
        ->and($metrics['kpis']['at_risk_count'])->toBe(1)
        // Reference figures: −3,5216% of R$ 999.999,96 (reduction); cumulative +2,4504% (increase).
        ->and($metrics['kpis']['at_risk'])->toBe('35216.36')
        ->and(bccomp($metrics['kpis']['to_request'], '0', 2))->toBe(1)
        ->and(collect($metrics['groups'])->firstWhere('category', 'aguardar_pedido')['label'])->toBe('Direito a pedir aumento');
});

it('opens the request page without writing and saves on the first change', function () {
    signIn($this->manager);

    $this->get("/contratos/{$this->increase->id}/pleito/pedido")->assertOk()
        ->assertSee('Pedido de reequilíbrio')
        ->assertSee('art. 376')
        ->assertSee('Planilha de custos')
        ->assertSee('Prefeitura Municipal de Vale Verde');
    expect(claimsOf($this->company))->toHaveCount(0);

    $this->put("/contratos/{$this->increase->id}/pleito/pedido", [
        'signatory_name' => 'Maria Exemplo',
        'signatory_role' => 'Sócia-administradora',
        'process_number' => 'PA 123/2024',
        'include_labor' => '1',
    ])->assertRedirect("/contratos/{$this->increase->id}/pleito/pedido")->assertSessionHas('status');

    $claim = claimsOf($this->company)->sole();
    expect($claim->kind)->toBe(ClaimKind::Request)
        ->and($claim->status)->toBe(ClaimStatus::ToFile)
        ->and($claim->fields['signatory_name'])->toBe('Maria Exemplo')
        ->and($claim->fields['provisional_adjustment'])->toBe('0');

    $this->get("/contratos/{$this->increase->id}/pleito/pedido")->assertSee('Maria Exemplo')->assertSee('PA 123/2024');
});

it('generates the request as DOCX and PDF with the grounds, the calculation and the attachments', function () {
    signIn($this->manager);

    $docx = $this->get("/contratos/{$this->increase->id}/pleito/pedido/documento")->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    $path = tempnam(sys_get_temp_dir(), 'docx');
    file_put_contents($path, $docx->getContent());
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $xml = $zip->getFromName('word/document.xml');
    $zip->close();
    unlink($path);

    expect($xml)->toContain('EMP-AUM/2024')
        ->toContain('art. 376')
        ->toContain('art. 374')
        ->toContain('EC 141/2026')
        ->toContain('Documentos anexos')
        ->toContain('2,4504%');

    $pdf = $this->get("/contratos/{$this->increase->id}/pleito/pedido/documento?formato=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
    // Downloading does not open the claim either.
    expect(claimsOf($this->company))->toHaveCount(0);
});

it('follows the claim: filed needs date and number, keeps the history and audits the change', function () {
    signIn($this->manager);
    $url = "/contratos/{$this->increase->id}/pleito/pedido/situacao";

    $this->put($url, ['status' => 'protocolado'])->assertSessionHasErrors(['protocol_number'], null, 'status');
    $this->put($url, ['status' => 'bogus'])->assertSessionHasErrors(['status'], null, 'status');

    $this->put($url, ['status' => 'protocolado', 'filed_on' => '2026-12-01', 'protocol_number' => '2026/4571', 'note' => 'Setor de contratos'])
        ->assertRedirect("/contratos/{$this->increase->id}/pleito/pedido");

    $claim = claimsOf($this->company)->sole();
    expect($claim->status)->toBe(ClaimStatus::Filed)
        ->and($claim->protocol_number)->toBe('2026/4571')
        ->and(array_column($claim->history, 'status'))->toBe(['a_protocolar', 'protocolado']);

    $this->put($url, ['status' => 'deferido', 'decided_on' => '2026-11-30'])->assertSessionHasErrors(['decided_on'], null, 'status');
    $this->put($url, ['status' => 'em_analise'])->assertRedirect();

    $audit = app(TenantContext::class)->runAs($this->company, fn () => AuditLog::query()->where('action', AuditAction::ClaimStatusChanged)->orderBy('id')->get());
    expect($audit)->toHaveCount(2)
        ->and($audit[0]->description)->toContain('A protocolar → Protocolado (protocolo 2026/4571)');

    // Decision deadline: 90 days from the filing (art. 376, § 1º).
    $this->get("/contratos/{$this->increase->id}/pleito/pedido")->assertSee('01/03/2027');
    $this->get('/pleitos')->assertOk()->assertSee('Em análise')->assertSee('2026/4571');
});

it('prepares the reply to the reduction with the points to contest and the proofs checklist', function () {
    signIn($this->manager);
    $url = "/contratos/{$this->reduction->id}/pleito/manifestacao";

    $this->get($url)->assertOk()
        ->assertSee('Manifestação')
        ->assertSee('art. 375')
        ->assertSee('Pontos a contestar')
        ->assertSee('EFD-Contribuições')
        ->assertSee('ECF do último ano-calendário');

    $this->put($url, ['actual_materials_share' => '150'])->assertSessionHasErrors();

    $this->put($url, [
        'actual_materials_share' => '2,5',
        'notified_on' => '2026-12-10',
        'response_due_on' => '2026-12-20',
        'proofs_done' => ['efd', 'ecf'],
    ])->assertRedirect($url);

    $claim = claimsOf($this->company)->sole();
    expect($claim->kind)->toBe(ClaimKind::Defense)
        ->and($claim->fields['actual_materials_share'])->toBe('2.5000')
        ->and($claim->fields['proofs_done'])->toBe(['efd', 'ecf'])
        ->and($claim->response_due_on->toDateString())->toBe('2026-12-20');

    // The deadline from the notice is urgent (8 days) and shows on the dashboard.
    $this->get($url)->assertSee('20/12/2026')->assertSee('2,5');
    $this->get('/')->assertSee('Precisa da sua atenção');
    expect(app(TenantContext::class)->runAs($this->company, fn () => app(CompanyDashboardMetrics::class)->build($this->company))['kpis']['pressing_deadlines'])->toBeGreaterThanOrEqual(1);
});

it('lets the reader see and download but not change a claim', function () {
    signIn($this->reader);

    $this->get("/contratos/{$this->increase->id}/pleito/pedido")->assertOk()->assertDontSee('Salvar dados do documento');
    $this->get("/contratos/{$this->increase->id}/pleito/pedido/documento")->assertOk();
    $this->put("/contratos/{$this->increase->id}/pleito/pedido", ['notes' => 'x'])->assertForbidden();
    $this->put("/contratos/{$this->increase->id}/pleito/pedido/situacao", ['status' => 'em_analise'])->assertForbidden();
    $this->put("/contratos/{$this->increase->id}/dados-da-empresa", ['employee_count' => 3])->assertForbidden();
    expect(claimsOf($this->company))->toHaveCount(0);
});

it('saves the company data of the contract and asks to redo the analysis', function () {
    signIn($this->manager);

    $this->put("/contratos/{$this->reduction->id}/dados-da-empresa", [
        'contracting_party_name' => 'Câmara Municipal de Lago Claro',
        'contracting_party_cnpj' => '11.222.333/0001-81',
        'employee_count' => '0',
        'real_profit_cumulative_revenue' => '1',
    ])->assertRedirect()->assertSessionHas('status');

    $contract = $this->reduction->refresh();
    expect($contract->contracting_party_cnpj)->toBe('11222333000181')
        ->and($contract->employee_count)->toBe(0)
        ->and($contract->has_employee)->toBeFalse()
        ->and($contract->real_profit_cumulative_revenue)->toBeTrue();

    $this->put("/contratos/{$this->reduction->id}/dados-da-empresa", ['contracting_party_cnpj' => '11.222.333/0001-00'])
        ->assertSessionHasErrors(['contracting_party_cnpj'], null, 'companyData');

    // Redone, the cumulative revenue turns the reduction into an increase (reference: +1,7562%).
    $this->post("/contratos/{$this->reduction->id}/analises")->assertRedirect();
    $this->get("/contratos/{$this->reduction->id}")->assertSee('Você tem direito a pedir aumento');
});

it('serves the claims through the API (company only)', function () {
    Sanctum::actingAs($this->manager);
    $base = "/api/contracts/{$this->increase->id}/claims/pedido_reequilibrio";

    $this->getJson($base)->assertOk()->assertJsonPath('data.id', null)->assertJsonPath('data.status', 'a_protocolar');
    $this->patchJson($base, ['status' => 'protocolado'])->assertUnprocessable()->assertJsonValidationErrors('protocol_number');
    $this->patchJson($base, ['fields' => ['signatory_name' => 'Maria'], 'status' => 'protocolado', 'filed_on' => '2026-12-01', 'protocol_number' => 'P-1'])
        ->assertOk()
        ->assertJsonPath('data.status', 'protocolado')
        ->assertJsonPath('data.fields.signatory_name', 'Maria')
        ->assertJsonPath('data.deadlines.0.due', '2027-03-01');

    $this->getJson("$base/document")->assertOk()->assertJsonPath('data.kind', 'pedido_reequilibrio');
    $this->get("$base/document?format=docx")->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

    $this->getJson("/api/contracts/{$this->increase->id}")->assertOk()
        ->assertJsonPath('data.contracting_party_name', 'Prefeitura Municipal de Vale Verde')
        ->assertJsonPath('data.employee_count', 12)
        ->assertJsonPath('data.real_profit_cumulative_revenue', true);

    Sanctum::actingAs($this->reader);
    $this->patchJson($base, ['notes' => 'x'])->assertForbidden();
});
