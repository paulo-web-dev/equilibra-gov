<?php

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\FieldCatalog;
use App\Enums\ContractStatus;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\ExtractedField;
use App\Models\ExtractedFieldRevision;
use App\Models\Supplier;
use App\Models\Tenant;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| upload → job (sync queue in tests) → draft → field review → reviewed →
| analyses, with the extractor faked. The fake answers the engine's reference
| case (limpeza, lucro real, 10% materiais, 75% mão de obra, ISS 5%, CCT 44h).
*/

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TaxParameterSeeder::class);
    BrasilApiFake::answer(BrasilApiFake::company()); // not Simples: the regime read by the AI stays
    $this->user = actingAsTenantUser();
    $this->extractor = FakeContractExtractor::with();
    app()->instance(ContractExtractor::class, $this->extractor);
});

function uploadContract(string $marker = 'contrato', array $extra = []): int
{
    return test()->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload($marker), 'type' => 'contrato', ...$extra])
        ->assertAccepted()
        ->json('data.id');
}

function confirmAllFields(int $contractId): void
{
    foreach (FieldCatalog::keys() as $key) {
        test()->patchJson("/api/contracts/{$contractId}/fields/{$key}", ['confirm' => true])->assertOk();
    }
}

describe('extraction', function () {
    it('turns the uploaded document into a draft contract with evidence for every field', function () {
        $documentId = uploadContract();

        $document = ContractDocument::find($documentId);
        $contract = $document->contract;

        expect($document->extraction_status->value)->toBe('concluida')
            ->and($document->extraction_model)->toBe('claude-sonnet-5-5')
            ->and($document->input_tokens)->toBe(52000)
            ->and($contract->status)->toBe(ContractStatus::Draft)
            ->and($contract->number)->toBeNull()          // working values live in the fields until review
            ->and($contract->extractedFields()->count())->toBe(37)
            ->and($this->extractor->calls)->toHaveCount(1);

        $this->getJson("/api/contract-documents/{$documentId}")
            ->assertJsonPath('data.extraction.status', 'concluida')
            ->assertJsonPath('data.extraction.usage.estimated_cost_usd', '0.1392'); // (52k × 2 + 3.5k × 10 + 2.1k × 0.10) ÷ 1M = 0.13921

        $this->getJson("/api/contracts/{$contract->id}/fields")
            ->assertOk()
            ->assertJsonCount(37, 'data')
            ->assertJsonPath('data.0.field', 'number')
            ->assertJsonPath('data.0.label', 'Número do contrato')
            ->assertJsonPath('data.0.value', '015/2024')
            ->assertJsonPath('data.0.ai.confidence', 'alta')
            ->assertJsonPath('data.0.ai.excerpt', 'Trecho literal de number')
            ->assertJsonPath('data.0.ai.page', 2)
            ->assertJsonPath('data.0.ai.document_id', $documentId)
            ->assertJsonPath('data.0.reviewed', false)
            ->assertJsonPath('data.36.field', 'tax_risk_assigned_to_contractor')
            ->assertJsonPath('data.36.value', false);   // boolean as JSON boolean

        $balance = collect($this->getJson("/api/contracts/{$contract->id}/fields")->json('data'))->firstWhere('field', 'balance_value');
        expect($balance['value'])->toBeNull()
            ->and($balance['ai']['reason'])->toBe('Não consta no documento.');

        $this->getJson("/api/contracts/{$contract->id}")
            ->assertJsonPath('data.status', 'rascunho')
            ->assertJsonPath('data.category', null);
    });

    it('records a failed extraction without creating a contract', function () {
        app()->instance(ContractExtractor::class, FakeContractExtractor::failing('A IA recusou a leitura do documento.'));

        $documentId = uploadContract();

        $this->getJson("/api/contract-documents/{$documentId}")
            ->assertJsonPath('data.extraction.status', 'falhou')
            ->assertJsonPath('data.extraction.error', 'A IA recusou a leitura do documento.')
            ->assertJsonPath('data.contract_id', null);

        expect(Contract::count())->toBe(0);
    });

    it('consolidates a second document: fills empty fields, keeps reviewed ones and the contract identity fields', function () {
        $contractId = ContractDocument::find(uploadContract())->contract_id;
        $this->patchJson("/api/contracts/{$contractId}/fields/iss_rate", ['value' => '3'])->assertOk();

        app()->instance(ContractExtractor::class, FakeContractExtractor::with([
            'balance_value' => '400000.00',   // empty before → filled
            'iss_rate' => '2.0000',           // reviewed → kept
            'number' => '999/2099',           // already answered → kept
        ]));
        $second = uploadContract('planilha', ['contract_id' => $contractId, 'type' => 'planilha_custos']);

        $fields = ExtractedField::where('contract_id', $contractId)->get()->keyBy('field');

        expect($fields['balance_value']->value)->toBe('400000.00')
            ->and($fields['balance_value']->contract_document_id)->toBe($second)
            ->and($fields['iss_rate']->value)->toBe('3.0000')
            ->and($fields['number']->value)->toBe('015/2024')
            ->and(Contract::count())->toBe(1);
    });

    it('stores but does not extract a document sent to a reviewed contract', function () {
        $contract = Contract::factory()->create();

        $documentId = uploadContract('aditivo', ['contract_id' => $contract->id]);

        $this->getJson("/api/contract-documents/{$documentId}")->assertJsonPath('data.extraction.status', 'nao_aplicavel');
        expect($this->extractor->calls)->toBe([]);
    });
});

describe('review', function () {
    beforeEach(function () {
        $this->contractId = ContractDocument::find(uploadContract())->contract_id;
    });

    it('corrects a field, keeps the AI value and records who changed what', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/materials_share", ['value' => '12,5%'])
            ->assertOk()
            ->assertJsonPath('data.value', '12.5000')
            ->assertJsonPath('data.ai.value', '10.0000')
            ->assertJsonPath('data.corrected', true)
            ->assertJsonPath('data.reviewed', true)
            ->assertJsonPath('data.reviewed_by.id', $this->user->id)
            ->assertJsonPath('data.source', 'usuario')
            ->assertJsonPath('data.revisions.0.source', 'ia')
            ->assertJsonPath('data.revisions.0.user_id', null)
            ->assertJsonPath('data.revisions.0.new_value', '10.0000')
            ->assertJsonPath('data.revisions.1.source', 'usuario')
            ->assertJsonPath('data.revisions.1.previous_value', '10.0000')
            ->assertJsonPath('data.revisions.1.new_value', '12.5000')
            ->assertJsonPath('data.revisions.1.user_id', $this->user->id);

        // Back to the AI value: still reviewed, no longer "corrected", one more entry.
        $this->patchJson("/api/contracts/{$this->contractId}/fields/materials_share", ['value' => '10'])
            ->assertJsonPath('data.corrected', false)
            ->assertJsonCount(3, 'data.revisions');
    });

    it('confirms a value without creating a revision', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/number", ['confirm' => true])
            ->assertOk()
            ->assertJsonPath('data.reviewed', true)
            ->assertJsonPath('data.corrected', false);

        expect(ExtractedFieldRevision::where('source', 'usuario')->count())->toBe(0);
    });

    it('accepts null as "not in the contract" and booleans as JSON booleans', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/monthly_value", ['value' => null])
            ->assertJsonPath('data.value', null)
            ->assertJsonPath('data.corrected', true);

        $this->patchJson("/api/contracts/{$this->contractId}/fields/tax_risk_assigned_to_contractor", ['value' => true])
            ->assertJsonPath('data.value', true);
    });

    it('rejects values outside the field format, in Portuguese', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/contractor_cnpj", ['value' => '11.222.333/0001-99'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.value.0', 'CNPJ da contratada: "11.222.333/0001-99" não é um CNPJ válido.');

        $this->patchJson("/api/contracts/{$this->contractId}/fields/number", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['confirm']);

        $this->patchJson("/api/contracts/{$this->contractId}/fields/campo_inexistente", ['confirm' => true])->assertNotFound();
    });

    it('does not let the draft be edited through the contract endpoint', function () {
        $this->patchJson("/api/contracts/{$this->contractId}", ['number' => '1/2026'])
            ->assertConflict()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'rascunho'));
    });

    it('refuses to mark as reviewed while fields are pending', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/number", ['confirm' => true]);

        $response = $this->postJson("/api/contracts/{$this->contractId}/review")->assertUnprocessable();

        expect($response->json('pending_fields'))->toHaveCount(36)
            ->and($response->json('message'))->toContain('ainda não conferidos');
    });

    it('refuses to mark as reviewed without the identifying data', function () {
        confirmAllFields($this->contractId);
        $this->patchJson("/api/contracts/{$this->contractId}/fields/contractor_cnpj", ['value' => null]);

        $this->postJson("/api/contracts/{$this->contractId}/review")
            ->assertUnprocessable()
            ->assertJsonPath('missing_fields', ['contractor_cnpj'])
            ->assertJsonPath('message', 'Faltam dados obrigatórios do contrato: CNPJ da contratada.');
    });
});

describe('reviewed contract and analyses', function () {
    beforeEach(function () {
        $this->contractId = ContractDocument::find(uploadContract())->contract_id;
        confirmAllFields($this->contractId);
    });

    it('writes the values into the contract, creates the supplier and runs the engine', function () {
        $response = $this->postJson("/api/contracts/{$this->contractId}/review")->assertOk();

        $contract = Contract::with('supplier')->find($this->contractId);

        expect($contract->status)->toBe(ContractStatus::Reviewed)
            ->and($contract->number)->toBe('015/2024')
            ->and($contract->contracting_party_name)->toBe('Prefeitura Municipal de Exemplo')
            ->and($contract->contracting_party_cnpj)->toBe('46464646000120')
            ->and($contract->total_value)->toBe('1000000.00')
            ->and($contract->labor_share)->toBe('75.0000')
            ->and($contract->tax_risk_assigned_to_contractor)->toBeFalse()
            ->and($contract->reviewed_by)->toBe($this->user->id)
            ->and($contract->supplier->cnpj)->toBe('11222333000181')
            ->and($contract->supplier->legal_name)->toBe('Limpa Bem Serviços Ltda.')
            ->and($contract->supplier->tax_regime->value)->toBe('lucro_real');

        $analyses = collect($response->json('data.analyses'))->keyBy('scenario');

        expect($analyses)->toHaveCount(2)
            // Reference case of the engine, now fed by the extraction.
            ->and($analyses['principal']['reference_year'])->toBe(2027)
            ->and($analyses['principal']['calculable'])->toBeTrue()
            ->and($analyses['principal']['tax_variation_percent'])->toBe('-3.5216')
            ->and($analyses['principal']['variation_percent'])->toBe('-0.0754')
            ->and($analyses['principal']['variation_amount'])->toBe('-376.78')
            ->and($analyses['principal']['direction'])->toBe('reducao_de_oficio')
            ->and($analyses['alternativo']['tax_variation_percent'])->toBe('-3.5904')
            ->and($analyses['principal']['inputs']['base_value_source'])->toBe('saldo estimado a partir de 01/01/2027')
            ->and($analyses['principal']['base_value'])->toBe('499999.98')
            ->and($analyses['principal']['inputs']['balance']['calculation'])->toBe('Valor mensal R$ 83.333,33 × 6 meses (01/01/2027 a 30/06/2027) = R$ 499.999,98.')
            ->and($analyses['principal']['inputs']['iss_includes_ibs_cbs'])->toBeTrue()
            ->and($analyses['principal']['missing'])->toBe([])
            ->and($analyses['principal']['result']['memory'])->toContain('— Mão de obra (EC 141/2026) —');

        expect(Analysis::count())->toBe(2)
            ->and(Analysis::first()->tax_parameter_id)->not->toBeNull();
    });

    it('locks the fields once reviewed', function () {
        $this->postJson("/api/contracts/{$this->contractId}/review")->assertOk();

        $this->patchJson("/api/contracts/{$this->contractId}/fields/number", ['value' => '1/2026'])->assertConflict();
        $this->postJson("/api/contracts/{$this->contractId}/review")->assertConflict();
    });

    it('reuses the supplier with the same CNPJ in the tenant', function () {
        $existing = Supplier::factory()->create(['cnpj' => '11222333000181', 'legal_name' => 'Nome antigo', 'tax_regime' => null]);

        $this->postJson("/api/contracts/{$this->contractId}/review")->assertOk();

        expect(Supplier::count())->toBe(1)
            ->and(Contract::find($this->contractId)->supplier_id)->toBe($existing->id)
            ->and($existing->refresh()->tax_regime->value)->toBe('lucro_real')
            ->and($existing->legal_name)->toBe('Nome antigo');
    });

    it('uses the balance to execute as the base when there is one', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/balance_value", ['value' => '400000.00']);

        $analysis = collect($this->postJson("/api/contracts/{$this->contractId}/review")->json('data.analyses'))->firstWhere('scenario', 'principal');

        expect($analysis['base_value'])->toBe('400000.00')
            ->and($analysis['inputs']['base_value_source'])->toBe('saldo a executar a partir de 01/01/2027')
            ->and($analysis['inputs']['balance']['method'])->toBe('saldo_informado')
            ->and($analysis['tax_variation_percent'])->toBe('-3.5216');
    });

    it('does not presume missing inputs: says what is missing instead', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/materials_share", ['value' => null]);
        $this->patchJson("/api/contracts/{$this->contractId}/fields/cct_weekly_hours", ['value' => null]);

        $analysis = collect($this->postJson("/api/contracts/{$this->contractId}/review")->json('data.analyses'))->firstWhere('scenario', 'principal');

        expect($analysis['calculable'])->toBeFalse()
            ->and($analysis['tax_variation_percent'])->toBeNull()
            ->and($analysis['missing'][0])->toContain('materials_share');
    });

    it('runs the tax part and reports the 6x1 part as missing without CCT hours', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/cct_weekly_hours", ['value' => null]);

        $analysis = collect($this->postJson("/api/contracts/{$this->contractId}/review")->json('data.analyses'))->firstWhere('scenario', 'principal');

        expect($analysis['calculable'])->toBeTrue()
            ->and($analysis['tax_variation_percent'])->toBe('-3.5216')
            ->and($analysis['variation_percent'])->toBe('-3.5216')
            ->and($analysis['labor_variation_amount'])->toBeNull()
            ->and($analysis['missing'][0])->toContain('cct_weekly_hours');
    });

    it('reports a missing tax regime through the engine (not calculable, blocking alert)', function () {
        $this->patchJson("/api/contracts/{$this->contractId}/fields/contractor_tax_regime", ['value' => null]);

        $analysis = collect($this->postJson("/api/contracts/{$this->contractId}/review")->json('data.analyses'))->firstWhere('scenario', 'principal');

        expect($analysis['calculable'])->toBeFalse()
            ->and(collect($analysis['result']['alerts'])->pluck('code'))->toContain('missing_tax_regime');
    });

    it('reruns the analyses as a new run and lists the latest by default', function () {
        $this->postJson("/api/contracts/{$this->contractId}/review")->assertOk();

        $this->postJson("/api/contracts/{$this->contractId}/analyses")->assertCreated()->assertJsonCount(2, 'data');

        $this->getJson("/api/contracts/{$this->contractId}/analyses")->assertJsonCount(2, 'data');
        $this->getJson("/api/contracts/{$this->contractId}/analyses?all=1")->assertJsonCount(4, 'data');
        expect(Analysis::distinct()->count('run_uuid'))->toBe(2);
    });

    it('hides fields, review and analyses from another tenant', function () {
        $this->postJson("/api/contracts/{$this->contractId}/review")->assertOk();

        actingAsTenantUser(Tenant::factory()->create());

        $this->getJson("/api/contracts/{$this->contractId}/fields")->assertNotFound();
        $this->patchJson("/api/contracts/{$this->contractId}/fields/number", ['confirm' => true])->assertNotFound();
        $this->postJson("/api/contracts/{$this->contractId}/review")->assertNotFound();
        $this->getJson("/api/contracts/{$this->contractId}/analyses")->assertNotFound();
        $this->postJson("/api/contracts/{$this->contractId}/analyses")->assertNotFound();
    });

    it('blocks deleting a contract that has documents', function () {
        $this->postJson("/api/contracts/{$this->contractId}/review")->assertOk();

        $this->deleteJson("/api/contracts/{$this->contractId}")
            ->assertConflict()
            ->assertJsonPath('message', 'O contrato tem documentos enviados e não pode ser excluído.');
    });
});
