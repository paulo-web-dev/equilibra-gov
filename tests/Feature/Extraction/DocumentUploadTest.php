<?php

use App\Domain\Extraction\ContractExtractor;
use App\Jobs\ExtractContractDocument;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Services\Contracts\ContractEnricher;
use App\Services\Contracts\ExtractionRecorder;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

beforeEach(function () {
    Storage::fake('local');
    $this->user = actingAsTenantUser();
});

describe('upload', function () {
    it('stores the PDF in the tenant private folder and queues the extraction', function () {
        Queue::fake();

        $response = $this->postJson('/api/contract-documents', [
            'file' => FakeContractExtractor::upload(),
            'type' => 'contrato',
        ]);

        $response->assertAccepted()
            ->assertJsonPath('data.type', 'contrato')
            ->assertJsonPath('data.type_label', 'Contrato')
            ->assertJsonPath('data.extraction.status', 'pendente')
            ->assertJsonPath('data.sha256', hash('sha256', FakeContractExtractor::pdf()))
            ->assertJsonMissingPath('data.path');

        $document = ContractDocument::sole();

        expect($document->path)->toStartWith("tenants/{$this->user->tenant_id}/contract-documents/")
            ->and($document->disk)->toBe('local')
            ->and($document->uploaded_by)->toBe($this->user->id)
            ->and($document->contract_id)->toBeNull();

        Storage::disk('local')->assertExists($document->path);

        Queue::assertPushed(ExtractContractDocument::class, fn ($job) => $job->tenantId === $this->user->tenant_id && $job->documentId === $document->id);
    });

    it('accepts only PDFs, with Portuguese messages', function (UploadedFile $file) {
        Queue::fake();

        $this->postJson('/api/contract-documents', ['file' => $file, 'type' => 'contrato'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Envie o documento em PDF.']);

        Queue::assertNothingPushed();
    })->with([
        'image' => fn () => UploadedFile::fake()->image('contrato.png'),
        'word disguised as pdf' => fn () => UploadedFile::fake()->createWithContent('contrato.pdf', "PK\x03\x04 docx"),
    ]);

    it('validates type and size', function () {
        config(['equilibra.extraction.max_upload_kb' => 1]);

        $this->postJson('/api/contract-documents', [
            'file' => UploadedFile::fake()->createWithContent('grande.pdf', FakeContractExtractor::pdf(str_repeat('x', 2048))),
            'type' => 'contrato_social',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file', 'type'])
            ->assertJsonPath('errors.file.0', 'O arquivo arquivo não pode ter mais de 1 kilobytes.');
    });

    it('requires authentication', function () {
        app('auth')->forgetGuards();

        $this->postJson('/api/contract-documents', ['type' => 'contrato'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Não autenticado.');
    });
});

describe('duplicates (SHA-256)', function () {
    it('refuses the same file twice in the same tenant and points to the first one', function () {
        Queue::fake();

        $first = $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload(), 'type' => 'contrato'])->json('data.id');

        $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload(name: 'copia.pdf'), 'type' => 'aditivo'])
            ->assertConflict()
            ->assertJsonPath('message', 'Este arquivo já foi enviado (mesmo conteúdo, SHA-256 idêntico).')
            ->assertJsonPath('existing_document_id', $first);

        expect(ContractDocument::count())->toBe(1)
            ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
        Queue::assertPushed(ExtractContractDocument::class, 1);
    });

    it('accepts the same file in another tenant, without revealing it exists', function () {
        Queue::fake();
        $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload(), 'type' => 'contrato'])->assertAccepted();

        actingAsTenantUser(Tenant::factory()->create());

        $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload(), 'type' => 'contrato'])
            ->assertAccepted()
            ->assertJsonMissingPath('existing_document_id');

        expect(ContractDocument::withoutGlobalScope(TenantScope::class)->count())->toBe(2);
    });
});

describe('tenant isolation of files', function () {
    beforeEach(function () {
        Queue::fake();
        $this->documentId = $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload('segredo'), 'type' => 'contrato'])->json('data.id');
        $this->owner = $this->user;
    });

    it('lets the owner tenant download its file', function () {
        $response = $this->get("/api/contract-documents/{$this->documentId}/file");

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->streamedContent())->toBe(FakeContractExtractor::pdf('segredo'));
    });

    it('returns 404 to another tenant for metadata, file and listing', function () {
        actingAsTenantUser(Tenant::factory()->create());

        $this->getJson("/api/contract-documents/{$this->documentId}")->assertNotFound();
        $this->get("/api/contract-documents/{$this->documentId}/file")->assertNotFound();
        $this->getJson('/api/contract-documents')->assertOk()->assertJsonCount(0, 'data');
    });

    it('keeps each tenant in its own folder', function () {
        $other = actingAsTenantUser(Tenant::factory()->create());
        $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload('outro'), 'type' => 'contrato'])->assertAccepted();

        $paths = ContractDocument::withoutGlobalScope(TenantScope::class)->pluck('path', 'tenant_id');

        expect($paths[$this->owner->tenant_id])->toStartWith("tenants/{$this->owner->tenant_id}/")
            ->and($paths[$other->tenant_id])->toStartWith("tenants/{$other->tenant_id}/");
    });

    it('does not attach a document to another tenant contract', function () {
        $foreign = app(TenantContext::class)->runAs(Tenant::factory()->create(), fn () => Contract::factory()->create());

        $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload('x'), 'type' => 'aditivo', 'contract_id' => $foreign->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contract_id' => 'Contrato não encontrado.']);
    });

    it('runs the job inside the tenant of the document', function () {
        BrasilApiFake::answer(BrasilApiFake::company());
        $fake = FakeContractExtractor::with();
        app()->instance(ContractExtractor::class, $fake);
        app(TenantContext::class)->forget();

        (new ExtractContractDocument($this->owner->tenant_id, $this->documentId))->handle(
            app(TenantContext::class), $fake, app(ExtractionRecorder::class), app(ContractEnricher::class),
        );

        $contract = Contract::withoutGlobalScope(TenantScope::class)->sole();
        expect($contract->tenant_id)->toBe($this->owner->tenant_id)
            ->and($fake->calls[0]->pdf)->toBe(FakeContractExtractor::pdf('segredo'));
    });
});
