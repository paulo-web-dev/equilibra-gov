<?php

use App\Domain\Extraction\ContractExtractor;
use App\Enums\DocumentType;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\ExtractedField;
use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| Several documents of the same contract → one draft; each field keeps the
| document (and page) that supports it. Type informed or identified by the AI.
*/

beforeEach(function () {
    Storage::fake('local');
    BrasilApiFake::answer(BrasilApiFake::company());
    $this->user = actingAsTenantUser();
});

function sendDocument(string $marker, array $extra = []): ContractDocument
{
    $id = test()->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload($marker, "{$marker}.pdf"), ...$extra])
        ->assertAccepted()
        ->json('data.id');

    return ContractDocument::findOrFail($id);
}

describe('document type', function () {
    it('accepts an upload without type: the AI identifies it', function () {
        app()->instance(ContractExtractor::class, $fake = FakeContractExtractor::with(detectedType: DocumentType::Bdi));

        $document = sendDocument('sem-tipo');

        expect($fake->calls[0]->documentType)->toBeNull()
            ->and($document->type)->toBe(DocumentType::Bdi)
            ->and($document->type_source)->toBe('ia')
            ->and($document->detected_type_reason)->toBe('Título da primeira página: Composição do BDI');

        $this->getJson("/api/contract-documents/{$document->id}")
            ->assertJsonPath('data.type', 'bdi')
            ->assertJsonPath('data.type_source', 'ia')
            ->assertJsonPath('data.type_mismatch', false);
    });

    it('keeps the informed type and flags when the AI identifies another', function () {
        app()->instance(ContractExtractor::class, FakeContractExtractor::with(detectedType: DocumentType::Amendment));

        $document = sendDocument('informado', ['type' => 'contrato']);

        expect($document->type)->toBe(DocumentType::Contract)
            ->and($document->type_source)->toBe('usuario');

        $this->getJson("/api/contract-documents/{$document->id}")
            ->assertJsonPath('data.detected_type', 'aditivo')
            ->assertJsonPath('data.type_mismatch', true);
    });

    it('rejects an unknown type', function () {
        $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload(), 'type' => 'contrato_social'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    });
});

describe('consolidation of several documents in the API', function () {
    it('takes each field from the best document, with its evidence, and keeps the history', function () {
        $bdi = FakeContractExtractor::bdiSheet(['iss_rate' => '3.0000', 'pis_rate' => '0.6500', 'cofins_rate' => '3.0000', 'number' => '999/2099']);

        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([
            ['type' => DocumentType::Contract, 'values' => FakeContractExtractor::cleaningContract()],
            ['type' => DocumentType::Bdi, 'values' => $bdi],
            ['type' => DocumentType::Amendment, 'values' => ['total_value' => '1100000.00', 'ends_on' => '2026-06-30', 'number' => '015/2024']],
        ]));

        $contract = sendDocument('contrato')->contract;
        $bdiDocument = sendDocument('bdi', ['contract_id' => $contract->id]);
        $amendment = sendDocument('aditivo', ['contract_id' => $contract->id]);

        $fields = ExtractedField::where('contract_id', $contract->id)->get()->keyBy('field');

        expect($fields['iss_rate']->value)->toBe('3.0000')
            ->and($fields['iss_rate']->contract_document_id)->toBe($bdiDocument->id)
            ->and($fields['iss_rate']->source_detail)->toBe('Documento "bdi.pdf" (Composição do BDI), p. 2')
            ->and($fields['pis_rate']->value)->toBe('0.6500')
            ->and($fields['total_value']->value)->toBe('1100000.00')
            ->and($fields['total_value']->contract_document_id)->toBe($amendment->id)
            ->and($fields['number']->value)->toBe('015/2024')                     // the contract keeps identity fields
            ->and($fields['object']->contract_document_id)->toBe($contract->documents()->oldest('id')->value('id'))
            ->and($fields['iss_rate']->revisions()->pluck('new_value')->all())->toBe(['5.0000', '3.0000'])
            ->and(Contract::count())->toBe(1);
    });

    it('lets the enrichment re-resolve the regime after a new BDI arrives', function () {
        BrasilApiFake::answer(BrasilApiFake::company(['regime_tributario' => []]));
        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([
            ['type' => DocumentType::Contract, 'values' => [...FakeContractExtractor::cleaningContract(), 'pis_rate' => null, 'cofins_rate' => null, 'contractor_tax_regime' => null]],
            ['type' => DocumentType::Bdi, 'values' => FakeContractExtractor::bdiSheet(['pis_rate' => '0.6500', 'cofins_rate' => '3.0000'])],
        ]));

        $contract = sendDocument('contrato')->contract;
        expect(ExtractedField::where('contract_id', $contract->id)->where('field', 'contractor_tax_regime')->value('value'))->toBeNull();

        sendDocument('bdi', ['contract_id' => $contract->id]);

        $regime = ExtractedField::where('contract_id', $contract->id)->where('field', 'contractor_tax_regime')->first();
        expect($regime->value)->toBe('lucro_presumido')
            ->and($regime->source->value)->toBe('bdi');
    });
});

describe('equilibra:extrair with several files', function () {
    beforeEach(function () {
        $this->dir = storage_path('framework/testing/extrair-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        file_put_contents("{$this->dir}/01-contrato.pdf", "%PDF-1.4\ncontrato");
        file_put_contents("{$this->dir}/02-bdi.pdf", "%PDF-1.4\nbdi");
        file_put_contents("{$this->dir}/notas.txt", 'ignorado');

        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([
            ['type' => DocumentType::Contract, 'values' => FakeContractExtractor::cleaningContract()],
            ['type' => DocumentType::Bdi, 'values' => FakeContractExtractor::bdiSheet(['iss_rate' => '5.0000'])],
        ]));
    });

    afterEach(fn () => File::deleteDirectory($this->dir));

    it('reads every PDF of a folder and consolidates them, showing each field origin', function () {
        $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir]])
            ->expectsOutputToContain('[1/2] 01-contrato.pdf')
            ->expectsOutputToContain('tipo identificado: Contrato')
            ->expectsOutputToContain('[2/2] 02-bdi.pdf')
            ->expectsOutputToContain('tipo identificado: Composição do BDI')
            ->expectsOutputToContain('em 2 documento(s)')
            ->assertSuccessful();

        expect(Contract::withoutGlobalScopes()->count())->toBe(0); // nothing written
    });

    it('prints the consolidated JSON with the document of each field', function () {
        $exit = Artisan::call('equilibra:extrair', ['arquivos' => ["{$this->dir}/01-contrato.pdf", "{$this->dir}/02-bdi.pdf"], '--json' => true]);
        $output = Artisan::output();
        $json = json_decode(substr($output, strpos($output, "{\n")), true);

        expect($exit)->toBe(0)
            ->and($json['documents'])->toHaveCount(2)
            ->and($json['documents'][1]['detected_type'])->toBe('bdi')
            ->and($json['fields']['iss_rate'])->toMatchArray(['value' => '5.0000', 'document' => '02-bdi.pdf'])
            ->and($json['fields']['number'])->toMatchArray(['value' => '015/2024', 'document' => '01-contrato.pdf']);
    });

    it('saves one draft with every document when asked', function () {
        $tenant = Tenant::findOrFail($this->user->tenant_id);

        $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--salvar' => true, '--tenant' => (string) $tenant->id])
            ->expectsOutputToContain('Rascunho gravado: contrato')
            ->assertSuccessful();

        $contract = Contract::withoutGlobalScopes()->sole();
        $documents = ContractDocument::withoutGlobalScopes()->where('contract_id', $contract->id)->orderBy('id')->get();

        expect($documents)->toHaveCount(2)
            ->and($documents->pluck('type')->all())->toBe([DocumentType::Contract, DocumentType::Bdi])
            ->and($documents->pluck('type_source')->unique()->all())->toBe(['ia'])
            ->and(ExtractedField::withoutGlobalScopes()->where('contract_id', $contract->id)->where('field', 'iss_rate')->value('contract_document_id'))
            ->toBe($documents[1]->id)
            ->and($contract->enrichment)->toHaveKeys(['cnpj', 'regime', 'ibge']);

        Storage::disk('local')->assertExists($documents[0]->path);
    });

    it('refuses to save files already sent to the tenant, before spending tokens', function () {
        $tenant = Tenant::findOrFail($this->user->tenant_id);
        $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--salvar' => true, '--tenant' => (string) $tenant->id])->assertSuccessful();

        $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--salvar' => true, '--tenant' => (string) $tenant->id])
            ->expectsOutputToContain('Arquivos já enviados a este tenant')
            ->assertFailed();
    });

    it('requires --tenant to save, and rejects a missing path or an invalid type', function () {
        $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--salvar' => true])->expectsOutputToContain('--salvar exige --tenant')->assertFailed();
        $this->artisan('equilibra:extrair', ['arquivos' => ["{$this->dir}/nao-existe.pdf"]])->expectsOutputToContain('Arquivo ou pasta não encontrado')->assertFailed();
        $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--tipo' => 'xyz'])->expectsOutputToContain('Tipo inválido em --tipo')->assertFailed();
    });
});
