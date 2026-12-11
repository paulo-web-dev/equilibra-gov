<?php

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\FieldCatalog;
use App\Enums\ContractStatus;
use App\Enums\ExtractionStatus;
use App\Enums\TaxRegime;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\ExtractedField;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Contracts\DocumentIntake;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| Web interface (Blade, session auth): same services as the API, so these
| tests check the screens, the forms and the tenant boundary, not the engine.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TaxParameterSeeder::class);
    BrasilApiFake::answer(BrasilApiFake::company());
    $this->extractor = FakeContractExtractor::with();
    app()->instance(ContractExtractor::class, $this->extractor);

    $this->tenant = Tenant::factory()->create(['legal_name' => 'Prefeitura Municipal de Teste']);
    $this->user = User::factory()->for($this->tenant)->create(['email' => 'fiscal@teste.gov.test', 'password' => 'segredo-123']);
});

/** Signs in through the session guard, as the browser does. */
function signIn(?User $user = null): User
{
    $user ??= test()->user;
    test()->actingAs($user, 'web');

    return $user;
}

/** A reviewed and analyzed contract of the current tenant (reference cleaning case). */
function webAnalyzedContract(Tenant $tenant, string $number = '015/2024'): Contract
{
    return app(TenantContext::class)->runAs($tenant, function () use ($number) {
        $contract = Contract::factory()->dedicatedLabor()->for(Supplier::factory()->regime(TaxRegime::RealProfit))->create([
            'number' => $number,
            'object' => 'Serviços contínuos de limpeza e conservação',
            'total_value' => '3000000.00',
            'monthly_value' => '83333.33',
            'starts_on' => '2025-01-01',
            'ends_on' => '2027-12-31',
            'proposal_date' => '2024-06-10',
            'iss_rate' => '5.0000',
            'materials_share' => '10.0000',
            'labor_share' => '75.0000',
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
        ]);
        app(ContractAnalyzer::class)->run($contract);

        return $contract;
    });
}

describe('access', function () {
    it('sends guests to the login page', function () {
        $this->get('/')->assertRedirect('/entrar');
        $this->get('/contratos')->assertRedirect('/entrar');
        $this->get('/entrar')->assertOk()->assertSee('Entrar')->assertSee('E-mail');
    });

    it('signs in with e-mail and password, and out again', function () {
        $this->post('/entrar', ['email' => 'fiscal@teste.gov.test', 'password' => 'errada'])
            ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
        $this->assertGuest();

        $this->post('/entrar', ['email' => 'fiscal@teste.gov.test', 'password' => 'segredo-123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->user);

        $this->post('/sair')->assertRedirect('/entrar');
        $this->assertGuest();
    });

    it('keeps each public body inside its own data (404 for another tenant)', function () {
        $other = webAnalyzedContract(Tenant::factory()->create(['legal_name' => 'Outro Órgão']), '999/2026');
        $otherUser = User::factory()->for($other->tenant)->create();
        $document = app(TenantContext::class)->runAs($other->tenant_id, fn () => app(DocumentIntake::class)->receive(FakeContractExtractor::upload('alheio'), null, $otherUser));
        signIn();

        $this->get("/contratos/{$other->id}")->assertNotFound();
        $this->get("/contratos/{$other->id}/conferencia")->assertNotFound();
        $this->get("/contratos/{$other->id}/relatorio")->assertNotFound();
        $this->post("/contratos/{$other->id}/analises")->assertNotFound();
        $this->get("/documentos/{$document->id}/arquivo")->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('999/2026');
        $this->get('/contratos')->assertOk()->assertDontSee('999/2026');
    });
});

describe('portfolio and contract', function () {
    it('shows the portfolio grouped by what to do, with the impact', function () {
        $contract = webAnalyzedContract($this->tenant);
        signIn();

        $this->get('/')->assertOk()
            ->assertSee('Carteira de contratos')
            ->assertSee('Prefeitura Municipal de Teste')
            ->assertSeeInOrder(['Reduzir de ofício', '015/2024', '−3,52%', 'prioritário'])
            ->assertSee(route('contracts.show', $contract), false);

        $pdf = $this->get('/carteira.pdf')->assertOk();
        expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
            ->and(substr($pdf->getContent(), 0, 5))->toBe('%PDF-');
    });

    it('shows the analysis of a reviewed contract, the full report and the PDF', function () {
        $contract = webAnalyzedContract($this->tenant);
        signIn();

        $this->get("/contratos/{$contract->id}")->assertOk()
            ->assertSee('Contrato 015/2024')
            ->assertSee('Reduzir de ofício')
            ->assertSee('Até 31/12/2026 (recomendado)', false)
            ->assertSee('Recomendado (não é prazo legal)')
            ->assertSee(route('contracts.report', $contract), false);

        $this->get("/contratos/{$contract->id}/relatorio")->assertOk()->assertSee('Responsável pela análise');

        $pdf = $this->get("/contratos/{$contract->id}/relatorio?format=pdf")->assertOk();
        expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
            ->and($pdf->headers->get('Content-Disposition'))->toContain('relatorio-contrato-0152024.pdf');
    });

    it('runs a new analysis and keeps the earlier one', function () {
        $contract = webAnalyzedContract($this->tenant);
        signIn();

        $this->post("/contratos/{$contract->id}/analises")
            ->assertRedirect("/contratos/{$contract->id}")
            ->assertSessionHas('status', 'Análise refeita com os parâmetros atuais.');

        expect($contract->analyses()->distinct()->count('run_uuid'))->toBe(2);
    });

    it('lists and filters the contracts', function () {
        webAnalyzedContract($this->tenant);
        signIn();
        $this->post('/documentos', ['files' => [FakeContractExtractor::upload('rascunho')]]);

        $this->get('/contratos')->assertOk()->assertSee('015/2024')->assertSee('Rascunho');
        $this->get('/contratos?status=conferido')->assertOk()->assertSee('015/2024')->assertDontSee('Conferir</a>', false);
        $this->get('/contratos?q=limpeza')->assertOk()->assertSee('015/2024');
        $this->get('/contratos?q=inexistente')->assertOk()->assertSee('Nenhum contrato encontrado');
    });
});

describe('upload → review → analysis', function () {
    it('takes a PDF, extracts it into a draft and walks it to the report', function () {
        signIn();

        $this->get('/documentos/enviar')->assertOk()->assertSee('Identificar pela IA');
        $this->post('/documentos', ['files' => [FakeContractExtractor::upload()]])
            ->assertRedirect('/documentos')
            ->assertSessionHas('status', 'Documento recebido: contrato.pdf. A extração roda em segundo plano.');

        $document = ContractDocument::sole();
        $contract = $document->contract;
        expect($document->extraction_status)->toBe(ExtractionStatus::Completed)
            ->and($contract->status)->toBe(ContractStatus::Draft);

        $this->get('/documentos')->assertOk()->assertSee('contrato.pdf')->assertSee('Concluída')->assertSee('Conferir');
        $this->get("/contratos/{$contract->id}")->assertRedirect("/contratos/{$contract->id}/conferencia");
        $this->get("/contratos/{$contract->id}/conferencia")->assertOk()
            ->assertSee('Conferência do rascunho')
            ->assertSee('Trecho literal de number')
            ->assertSee('0 de '.count(FieldCatalog::keys()).' campos conferidos');

        // Correction in Brazilian notation, with the AI value kept for the audit.
        $this->post("/contratos/{$contract->id}/campos/monthly_value", ['value' => '84.000,00', 'action' => 'save'])
            ->assertRedirect(route('contracts.review', $contract).'#campo-monthly_value');
        $field = ExtractedField::where('field', 'monthly_value')->sole();
        expect($field->value)->toBe('84000.00')->and($field->ai_value)->toBe('83333.33')->and($field->corrected)->toBeTrue()
            ->and($field->revisions()->reorder()->latest('id')->first()->user_id)->toBe($this->user->id);

        // Invalid value: the error stays on the field.
        $this->post("/contratos/{$contract->id}/campos/total_value", ['value' => 'muito dinheiro', 'action' => 'save'])
            ->assertSessionHasErrors('field.total_value');

        // "Não consta": null on purpose.
        $this->post("/contratos/{$contract->id}/campos/cprb_rate", ['absent' => '1', 'action' => 'save'])->assertRedirect();
        expect(ExtractedField::where('field', 'cprb_rate')->value('value'))->toBeNull();

        // Can't be marked as reviewed with fields pending.
        $this->post("/contratos/{$contract->id}/conferir")->assertSessionHas('error');

        $this->post("/contratos/{$contract->id}/campos-alta-confianca")->assertSessionHas('status');
        foreach (ExtractedField::whereNull('reviewed_at')->pluck('field') as $key) {
            $this->post("/contratos/{$contract->id}/campos/{$key}", ['action' => 'confirm'])->assertRedirect();
        }

        $this->post("/contratos/{$contract->id}/conferir")
            ->assertRedirect("/contratos/{$contract->id}")
            ->assertSessionHas('status', 'Contrato conferido. A análise foi gerada com os parâmetros vigentes.');

        expect($contract->refresh()->status)->toBe(ContractStatus::Reviewed)->and($contract->analyses()->count())->toBeGreaterThan(0);
        $this->get("/contratos/{$contract->id}")->assertOk()->assertSee('Reduzir de ofício')->assertSee('Baixar relatório (PDF)');
        $this->get("/contratos/{$contract->id}/conferencia")->assertRedirect("/contratos/{$contract->id}");
    });

    it('puts several files sent together into one draft', function () {
        signIn();

        $this->post('/documentos', ['files' => [FakeContractExtractor::upload('a', 'contrato.pdf'), FakeContractExtractor::upload('b', 'aditivo.pdf')]])
            ->assertSessionHas('status', '2 documentos recebidos. A extração roda em segundo plano.');

        expect(Contract::count())->toBe(1)
            ->and(ContractDocument::pluck('contract_id')->unique()->all())->toBe([Contract::sole()->id]);
    });

    it('joins a file to an existing draft', function () {
        signIn();
        $this->post('/documentos', ['files' => [FakeContractExtractor::upload('a')]]);
        $draft = Contract::sole();

        $this->get("/documentos/enviar?contrato={$draft->id}")->assertOk()->assertSee("Rascunho #{$draft->id}");
        $this->post('/documentos', ['files' => [FakeContractExtractor::upload('b', 'bdi.pdf')], 'contract_id' => $draft->id])->assertRedirect('/documentos');

        expect(Contract::count())->toBe(1)->and($draft->documents()->count())->toBe(2);
    });

    it('refuses a duplicate file without leaving an empty draft behind', function () {
        signIn();
        $this->post('/documentos', ['files' => [FakeContractExtractor::upload('a')]]);

        $this->post('/documentos', ['files' => [FakeContractExtractor::upload('a', 'copia.pdf'), FakeContractExtractor::upload('a', 'outra-copia.pdf')]])
            ->assertSessionHas('refused', fn (array $lines) => count($lines) === 2 && str_contains($lines[0], 'copia.pdf'));

        expect(Contract::count())->toBe(1)->and(ContractDocument::count())->toBe(1);
    });

    it('accepts only PDF files', function () {
        signIn();

        $this->post('/documentos', ['files' => [UploadedFile::fake()->createWithContent('nota.txt', 'texto')]])
            ->assertSessionHasErrors('files.0');
        $this->post('/documentos', [])->assertSessionHasErrors(['files' => 'Escolha pelo menos um arquivo PDF.']);
    });

    it('extracts again a document the triage skipped', function () {
        signIn();
        $document = app(TenantContext::class)->runAs($this->tenant, fn () => app(DocumentIntake::class)->receive(FakeContractExtractor::upload('projeto', 'projeto.pdf'), null, $this->user, queue: false));
        $document->update(['extraction_status' => ExtractionStatus::SkippedByTriage, 'triage_reason' => 'Projeto elétrico (prancha).']);

        $this->get('/documentos')->assertOk()->assertSee('Pulado na triagem')->assertSee('Extrair mesmo assim');
        $this->post("/documentos/{$document->id}/extrair")->assertSessionHas('status');

        expect($document->refresh()->extraction_status)->toBe(ExtractionStatus::Completed);
    });
});

describe('side-by-side review and dashboard cards', function () {
    it('opens the PDF (local PDF.js) beside the fields, with the evidence of each field and its confidence colour', function () {
        signIn();
        $this->post('/documentos', ['files' => [FakeContractExtractor::upload()]]);
        $contract = Contract::sole();
        $document = ContractDocument::sole();
        $number = ExtractedField::where('field', 'number')->sole();
        $number->update(['confidence' => 'media']);

        $html = $this->get("/contratos/{$contract->id}/conferencia")->assertOk()
            ->assertSee('id="pdf-viewer"', false)
            ->assertSee(asset('vendor/pdfjs/pdf.min.mjs'), false)
            ->assertSee(asset('vendor/pdfjs/pdf.worker.min.mjs'), false)
            ->assertSee(asset('js/review-viewer.js'), false)
            ->assertSee(route('documents.file', $document), false)
            ->assertDontSee('cdn', false)
            ->assertSee('confiança alta')
            ->getContent();

        // Each field carries its document, page and excerpt for the viewer.
        expect($html)->toMatch('/id="campo-number"[^>]*class="[^"]*conf-media[^"]*"|class="[^"]*conf-media[^"]*"[^>]*\s*data-document="'.$document->id.'" data-page="'.$number->ai_page.'" data-excerpt="Trecho literal de number"/s')
            ->and($html)->toContain('data-document="'.$document->id.'" data-page="'.$number->ai_page.'" data-excerpt="Trecho literal de number"')
            ->and(substr_count($html, 'conf-alta'))->toBeGreaterThan(0);
    });

    it('ships PDF.js locally, with its license', function () {
        foreach (['pdf.min.mjs', 'pdf.worker.min.mjs', 'LICENSE', 'cmaps/UniJIS-UCS2-H.bcmap', 'standard_fonts/FoxitSerif.pfb'] as $file) {
            expect(public_path("vendor/pdfjs/{$file}"))->toBeFile();
        }
        expect(file_get_contents(public_path('vendor/pdfjs/LICENSE')))->toContain('Apache License')
            ->and(file_get_contents(public_path('js/review-viewer.js')))->not->toContain('http');
    });

    it('shows the review without the viewer while nothing was extracted', function () {
        signIn();
        $draft = app(TenantContext::class)->runAs($this->tenant, function () {
            $contract = new Contract;
            $contract->status = ContractStatus::Draft;
            $contract->save();

            return $contract;
        });

        $this->get("/contratos/{$draft->id}/conferencia")->assertOk()
            ->assertDontSee('id="pdf-viewer"', false)
            ->assertSee('Nenhum campo extraído ainda');
    });

    it('puts the totals of each group at the top of the dashboard', function () {
        webAnalyzedContract($this->tenant, '015/2024');
        webAnalyzedContract($this->tenant, '016/2024');
        signIn();

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Reduzir de ofício', '2 <small class="unit">contratos</small>', 'data-testid="soma-reduzir_de_oficio">−R$ 70.432,72', 'redução somada sobre R$ 1.999.999,92 de saldo'], false)
            ->assertSeeInOrder(['Aguardar pedido', '0 <small class="unit">contratos</small>', 'data-testid="soma-aguardar_pedido">R$ 0,00'], false);
    });
});

it('warns on the review when "no employee" contradicts dedicated labor (lucro real)', function () {
    signIn();
    $this->post('/documentos', ['files' => [FakeContractExtractor::upload()]]);
    $contract = Contract::sole();
    $url = "/contratos/{$contract->id}/conferencia";

    $this->get($url)->assertOk()->assertDontSee('Dado incoerente com dedicação exclusiva de mão de obra');

    ExtractedField::where('field', 'has_employee')->sole()->update(['value' => 'false']);

    $this->get($url)->assertOk()
        ->assertSee('Dado incoerente com dedicação exclusiva de mão de obra: confira.')
        ->assertSee('Possui empregado na execução');
});
