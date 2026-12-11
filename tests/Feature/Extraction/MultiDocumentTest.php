<?php

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\DocumentTriage;
use App\Domain\Extraction\ExtractionTokenCounter;
use App\Enums\DocumentType;
use App\Enums\TriageCategory;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\ExtractedField;
use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;
use Tests\Support\FakeDocumentTriage;
use Tests\Support\FakeTokenCounter;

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

/*
| Regressions from the real test with the folder of the 20 houses (edital +
| BDI + projects): the BDI regime, the reasons of empty fields, the tax-risk
| clause and the triage before the extraction.
*/
describe('real folder (20 casas) regressions', function () {
    beforeEach(function () {
        $this->dir = storage_path('framework/testing/casas-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        $this->edital = [...FakeContractExtractor::cleaningContract(),
            'contractor_cnpj' => null, 'contractor_name' => null, 'contractor_tax_regime' => null, 'monthly_value' => null,
            'pis_rate' => null, 'cofins_rate' => null, 'pis_cofins_rate' => null, 'tax_risk_assigned_to_contractor' => 'true'];
        $this->bdi = FakeContractExtractor::bdiSheet(['pis_rate' => null, 'cofins_rate' => null, 'pis_cofins_rate' => '3.6500', 'iss_rate' => '5.0000']);
    });

    afterEach(fn () => File::deleteDirectory($this->dir));

    function folder(string $dir, array $names): void
    {
        foreach ($names as $name) {
            file_put_contents("{$dir}/{$name}", FakeContractExtractor::pdf($name));
        }
    }

    function runJson(array $arguments): array
    {
        expect(Artisan::call('equilibra:extrair', [...$arguments, '--json' => true]))->toBe(0);
        $output = Artisan::output();

        return json_decode(substr($output, strpos($output, "{\n")), true);
    }

    it('suggests lucro presumido from a BDI with PIS + Cofins = 3,65% in the consolidated draft (no CNPJ yet)', function () {
        folder($this->dir, ['01-edital.pdf', '02-bdi.pdf']);
        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([
            ['type' => DocumentType::Notice, 'values' => $this->edital],
            ['type' => DocumentType::Bdi, 'values' => $this->bdi],
        ]));

        $json = runJson(['arquivos' => [$this->dir]]);

        expect($json['fields']['contractor_tax_regime'])->toMatchArray(['value' => 'lucro_presumido', 'confidence' => 'media'])
            ->and($json['fields']['contractor_tax_regime']['reason'])->toContain('PIS + Cofins no BDI = 3,65%, regime cumulativo')
            ->and($json['origins']['contractor_tax_regime'])->toBe('Sugerido pelo BDI do contrato');
    });

    it('keeps the BDI above the ECF when the CNPJ is known, flagging the divergence', function () {
        folder($this->dir, ['01-contrato.pdf', '02-bdi.pdf']);
        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([
            ['type' => DocumentType::Contract, 'values' => [...$this->edital, 'contractor_cnpj' => '11222333000181']],
            ['type' => DocumentType::Bdi, 'values' => $this->bdi],
        ]));

        $json = runJson(['arquivos' => [$this->dir]]);

        expect($json['fields']['contractor_tax_regime']['value'])->toBe('lucro_presumido')
            ->and(collect($json['alerts'])->pluck('code'))->toContain('bdi_ecf_diverge', 'regime_choice_required');
    });

    it('does the same in the API flow (edital, then the BDI)', function () {
        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([
            ['type' => DocumentType::Notice, 'values' => $this->edital],
            ['type' => DocumentType::Bdi, 'values' => $this->bdi],
        ]));

        $contract = sendDocument('edital')->contract;
        sendDocument('bdi', ['contract_id' => $contract->id]);

        $regime = ExtractedField::where('contract_id', $contract->id)->where('field', 'contractor_tax_regime')->first();
        expect($regime->value)->toBe('lucro_presumido')
            ->and($regime->source->value)->toBe('bdi')
            ->and($regime->confidence->value)->toBe('media');
    });

    it('lists every document read as the reason of a field none of them has (CLI)', function () {
        folder($this->dir, ['01-edital.pdf', '02-bdi.pdf']);
        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([
            ['type' => DocumentType::Notice, 'values' => $this->edital],
            ['type' => DocumentType::Bdi, 'values' => $this->bdi],
        ]));

        $json = runJson(['arquivos' => [$this->dir]]);

        expect($json['fields']['monthly_value'])->toMatchArray(['value' => null, 'document' => null])
            ->and($json['fields']['monthly_value']['reason'])
            ->toBe('Não encontrado em nenhum dos 2 documentos lidos: "01-edital.pdf" (Edital), "02-bdi.pdf" (Composição do BDI).');
    });

    it('lists every document read as the reason of a field none of them has (API)', function () {
        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([
            ['type' => DocumentType::Notice, 'values' => $this->edital],
            ['type' => DocumentType::Bdi, 'values' => $this->bdi],
        ]));

        $contract = sendDocument('edital', ['type' => 'edital'])->contract;
        sendDocument('bdi', ['contract_id' => $contract->id, 'type' => 'bdi']);

        expect(ExtractedField::where('contract_id', $contract->id)->where('field', 'monthly_value')->value('ai_reason'))
            ->toBe('Não encontrado em nenhum dos 2 documentos lidos: "edital.pdf" (Edital), "bdi.pdf" (Composição do BDI).');
    });

    it('reminds art. 374, §2º, when a clause puts the taxes on the contractor (CLI and draft)', function () {
        folder($this->dir, ['01-edital.pdf']);
        app()->instance(ContractExtractor::class, FakeContractExtractor::sequence([['type' => DocumentType::Notice, 'values' => $this->edital]]));

        $alert = collect(runJson(['arquivos' => [$this->dir]])['alerts'])->firstWhere('code', 'tax_risk_on_contractor');
        expect($alert['message'])->toContain('o art. 374, §2º, da LC 214/2025 garante-o mesmo assim');

        app()->instance(ContractExtractor::class, FakeContractExtractor::with(['tax_risk_assigned_to_contractor' => 'true']));
        $contract = sendDocument('contrato')->contract;

        expect(collect($this->getJson("/api/contracts/{$contract->id}/fields")->json('meta.alerts'))->pluck('code'))
            ->toContain('tax_risk_on_contractor');
    });

    describe('triage in the command', function () {
        beforeEach(function () {
            config(['equilibra.triage.enabled' => true]);
            app()->instance(DocumentTriage::class, $this->triage = new FakeDocumentTriage([
                'projeto' => TriageCategory::EngineeringProject,
                'aviso' => TriageCategory::SessionNotice,
                'bdi' => TriageCategory::Bdi,
                'edital' => TriageCategory::Notice,
            ]));
            folder($this->dir, ['01-edital.pdf', '02-bdi.pdf', '03-projeto_eletrico.pdf', '04-aviso_de_sessao.pdf']);
            app()->instance(ContractExtractor::class, $this->extractor = FakeContractExtractor::sequence([
                ['type' => DocumentType::Notice, 'values' => $this->edital],
                ['type' => DocumentType::Bdi, 'values' => $this->bdi],
                ['type' => DocumentType::Contract, 'values' => []],
                ['type' => DocumentType::Contract, 'values' => []],
            ]));
        });

        it('skips projects and session notices, lists them and extracts the rest with the type hint', function () {
            $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir]])
                ->expectsOutputToContain('triagem: Projeto de engenharia ou arquitetura (PDF digitalizado, US$ 0.000195) → pular')
                ->expectsOutputToContain('Pulados na triagem')
                ->expectsOutputToContain('(2 pulado(s) na triagem)')
                ->assertSuccessful();

            expect($this->extractor->calls)->toHaveCount(2)
                ->and($this->extractor->calls[1]->documentType)->toBe(DocumentType::Bdi)
                ->and($this->extractor->calls[1]->typeFromTriage)->toBeTrue();
        });

        it('extracts everything with --todos', function () {
            $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--todos' => true])
                ->expectsOutputToContain('→ extrair (--todos)')
                ->assertSuccessful();

            expect($this->extractor->calls)->toHaveCount(4);
        });

        it('does not triage when --tipo is given', function () {
            $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--tipo' => 'contrato'])->assertSuccessful();

            expect($this->triage->calls)->toBe([])
                ->and($this->extractor->calls)->toHaveCount(4);
        });

        it('saves the skipped files with the draft, not extracted', function () {
            $tenant = Tenant::findOrFail($this->user->tenant_id);

            $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--salvar' => true, '--tenant' => (string) $tenant->id])
                ->expectsOutputToContain('2 documento(s) extraído(s) e 2 pulado(s) na triagem')
                ->assertSuccessful();

            $documents = ContractDocument::withoutGlobalScopes()->orderBy('id')->get();

            expect($documents->pluck('extraction_status')->map->value->all())->toBe(['concluida', 'concluida', 'pulado_triagem', 'pulado_triagem'])
                ->and($documents->pluck('contract_id')->unique())->toHaveCount(1)
                ->and($documents[2]->triage_category)->toBe(TriageCategory::EngineeringProject);
        });

        it('estimates the cost without extracting: triage plus counted tokens', function () {
            app()->instance(ExtractionTokenCounter::class, $counter = new FakeTokenCounter);

            $this->artisan('equilibra:extrair', ['arquivos' => [$this->dir], '--estimar' => true])
                ->expectsOutputToContain('Sem triagem: 4 arquivos')
                ->expectsOutputToContain('Com triagem: 2 arquivos extraídos')
                ->assertSuccessful();

            expect($this->extractor->calls)->toBe([])
                ->and($counter->calls)->toHaveCount(4)
                ->and($counter->calls[1]->documentType)->toBe(DocumentType::Bdi);
        });
    });
});
