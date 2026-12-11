<?php

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\DocumentTriage;
use App\Domain\Extraction\ExtractionBatch;
use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Enums\TriageCategory;
use App\Jobs\CollectExtractionBatch;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Services\Extraction\DocumentScreener;
use App\Support\PdfRenderer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;
use Tests\Support\FakeDocumentTriage;
use Tests\Support\FakeExtractionBatch;
use Tests\Support\PdfFactory;

beforeEach(function () {
    Storage::fake('local');
    BrasilApiFake::answer(BrasilApiFake::company());
    $this->user = actingAsTenantUser();

    config(['equilibra.triage.enabled' => true]);
    $this->triage = new FakeDocumentTriage([
        'projeto' => TriageCategory::EngineeringProject,
        'memorial' => TriageCategory::Memorial,
        'parecer' => TriageCategory::Opinion,
        'aviso' => TriageCategory::SessionNotice,
        'bdi' => TriageCategory::Bdi,
        'curriculo' => TriageCategory::NotProcurement,
    ]);
    app()->instance(DocumentTriage::class, $this->triage);

    $this->extractor = FakeContractExtractor::with();
    app()->instance(ContractExtractor::class, $this->extractor);
});

function sendFile(string $name, array $extra = [], ?string $content = null): ContractDocument
{
    $file = UploadedFile::fake()->createWithContent($name, $content ?? FakeContractExtractor::pdf($name));
    $id = test()->postJson('/api/contract-documents', ['file' => $file, ...$extra])->assertAccepted()->json('data.id');

    return ContractDocument::findOrFail($id);
}

describe('screener', function () {
    it('sends only the first-page text when the PDF has one', function () {
        $pdf = PdfFactory::withText(['QUADRO DE COMPOSICAO DO BDI', str_repeat('AC 3,00% SG 0,80% R 0,97% ', 12)], pages: 3);

        $screening = app(DocumentScreener::class)->screen($pdf, 'bdi.pdf');

        expect($screening->result->category)->toBe(TriageCategory::Bdi)
            ->and($this->triage->calls[0]->firstPageText)->toContain('QUADRO DE COMPOSICAO DO BDI')
            ->and($this->triage->calls[0]->pdf)->toBeNull();
    });

    it('sends the PDF when the first page has no text (scanned)', function () {
        app(DocumentScreener::class)->screen(PdfFactory::withoutText(), 'digitalizado.pdf');

        expect($this->triage->calls[0]->firstPageText)->toBeNull()
            ->and($this->triage->calls[0]->pdf)->toStartWith('%PDF');
    });

    it('does not triage files above the size limit, nor when disabled; a failure never blocks', function () {
        $small = new DocumentScreener($this->triage, maxTextBytes: 100);
        $off = new DocumentScreener($this->triage, enabled: false);
        $failing = new DocumentScreener(new FakeDocumentTriage(failWith: 'sem crédito'));

        expect($small->screen(str_repeat('x', 2 * 1048576), 'edital.pdf')->note)->toContain('sem triagem: arquivo de 2,0 MB')
            ->and($off->screen('%PDF', 'a.pdf')->note)->toBe('triagem desativada')
            ->and($failing->screen(PdfFactory::withoutText(), 'a.pdf')->note)->toBe('triagem indisponível (sem crédito); extraído direto')
            ->and($failing->screen(PdfFactory::withoutText(), 'a.pdf')->skip())->toBeFalse()
            ->and($this->triage->calls)->toBe([]);
    });
});

describe('triage in the queue flow', function () {
    it('skips an engineering project: stored, not extracted, with the triage', function () {
        $document = sendFile('projeto_eletrico.pdf');

        expect($document->extraction_status)->toBe(ExtractionStatus::SkippedByTriage)
            ->and($document->triage_category)->toBe(TriageCategory::EngineeringProject)
            ->and($document->contract_id)->toBeNull()
            ->and($this->extractor->calls)->toBe([])
            ->and(Contract::count())->toBe(0);

        $this->getJson("/api/contract-documents/{$document->id}")
            ->assertJsonPath('data.extraction.status', 'pulado_triagem')
            ->assertJsonPath('data.extraction.status_label', 'Pulado na triagem')
            ->assertJsonPath('data.triage.category', 'projeto_engenharia')
            ->assertJsonPath('data.triage.skipped', true)
            ->assertJsonPath('data.triage.estimated_cost_usd', '0.000195'); // Haiku: 1.200 × 0,10 + 150 × 0,50 por milhão
    });

    it('extracts a skipped document on demand, without triage', function () {
        $document = sendFile('memorial_descritivo.pdf');

        $this->postJson("/api/contract-documents/{$document->id}/extract")
            ->assertAccepted(); // the test queue is sync: already extracted

        expect($document->refresh()->extraction_status)->toBe(ExtractionStatus::Completed)
            ->and($document->contract_id)->not->toBeNull()
            ->and($this->triage->calls)->toHaveCount(1);

        $this->postJson("/api/contract-documents/{$document->id}/extract")->assertConflict();
    });

    it('extracts anyway when the upload says force', function () {
        expect(sendFile('parecer_tecnico.pdf', ['force' => true])->extraction_status)->toBe(ExtractionStatus::Completed);
    });

    it('passes the triage type to the extraction as a hint', function () {
        $document = sendFile('bdi_21035044.pdf');

        expect($this->extractor->calls[0]->documentType)->toBe(DocumentType::Bdi)
            ->and($this->extractor->calls[0]->typeFromTriage)->toBeTrue()
            ->and($document->type)->toBe(DocumentType::Bdi)
            ->and($document->type_source)->toBe('ia');
    });

    it('does not triage a document whose type the user informed', function () {
        sendFile('projeto_eletrico.pdf', ['type' => 'contrato']);

        expect($this->triage->calls)->toBe([])
            ->and($this->extractor->calls)->toHaveCount(1);
    });

    it('extracts without triage when the triage fails', function () {
        app()->instance(DocumentTriage::class, new FakeDocumentTriage(failWith: 'API fora do ar'));

        $document = sendFile('aviso_de_sessao.pdf');

        expect($document->extraction_status)->toBe(ExtractionStatus::Completed)
            ->and($document->triage_category)->toBeNull()
            ->and($document->triage_reason)->toBe('triagem indisponível (API fora do ar); extraído direto');
    });
});

describe('Batch API in the queue flow', function () {
    beforeEach(function () {
        config(['equilibra.extraction.batch' => true]);
    });

    it('submits to the batch, polls with backoff and records the draft at half the price', function () {
        Queue::fake([CollectExtractionBatch::class]);
        app()->instance(ExtractionBatch::class, $batch = new FakeExtractionBatch($this->extractor, pendingPolls: 1));

        $document = sendFile('contrato.pdf', ['type' => 'contrato']);

        expect($document->extraction_status)->toBe(ExtractionStatus::Batched)
            ->and($document->extraction_batch_id)->toBe('msgbatch_0_doc_'.$document->id)
            ->and($this->extractor->calls)->toBe([]);
        Queue::assertPushed(CollectExtractionBatch::class, fn ($job) => $job->attempt === 1 && $job->delay !== null);

        app()->call([new CollectExtractionBatch($this->user->tenant_id, $document->id), 'handle']); // still processing
        expect($document->refresh()->extraction_status)->toBe(ExtractionStatus::Batched);
        Queue::assertPushed(CollectExtractionBatch::class, fn ($job) => $job->attempt === 2);

        app()->call([new CollectExtractionBatch($this->user->tenant_id, $document->id, 2), 'handle']); // done

        expect($document->refresh()->extraction_status)->toBe(ExtractionStatus::Completed)
            ->and($document->contract_id)->not->toBeNull();

        $this->getJson("/api/contract-documents/{$document->id}")
            ->assertJsonPath('data.extraction.batch', true)
            ->assertJsonPath('data.extraction.usage.estimated_cost_usd', '0.0696'); // direct: 0.1392
    });

    it('runs triage first and does not submit a skipped file', function () {
        app()->instance(ExtractionBatch::class, $batch = new FakeExtractionBatch($this->extractor));

        expect(sendFile('projeto_hidraulico.pdf')->extraction_status)->toBe(ExtractionStatus::SkippedByTriage)
            ->and($batch->submitted)->toBe([]);
    });

    it('retries directly, with fallback, when the model refuses inside the batch', function () {
        app()->instance(ExtractionBatch::class, new FakeExtractionBatch($this->extractor, pendingPolls: 0, refuse: true));

        $document = sendFile('contrato.pdf', ['type' => 'contrato']);

        expect($document->extraction_status)->toBe(ExtractionStatus::Completed)
            ->and($document->extraction_batch_id)->toBeNull() // charged at the direct price
            ->and($this->extractor->calls)->toHaveCount(1);
    });

    it('marks the document as failed when the batch errors or never ends', function () {
        app()->instance(ExtractionBatch::class, new FakeExtractionBatch($this->extractor, pendingPolls: 0, failWith: 'O lote da API do Claude expirou (24 h) sem processar o documento.'));

        expect(sendFile('contrato.pdf', ['type' => 'contrato'])->extraction_error)->toBe('O lote da API do Claude expirou (24 h) sem processar o documento.');

        Queue::fake([CollectExtractionBatch::class]);
        app()->instance(ExtractionBatch::class, new FakeExtractionBatch($this->extractor, pendingPolls: 99));
        $late = sendFile('aditivo.pdf', ['type' => 'aditivo']);

        $this->travel(27)->hours();
        app()->call([new CollectExtractionBatch($this->user->tenant_id, $late->id, 30), 'handle']);

        expect($late->refresh()->extraction_status)->toBe(ExtractionStatus::Failed)
            ->and($late->extraction_error)->toBe('O lote da API do Claude não terminou em 26 h.');
    });
});

describe('reports of Equilibra.gov and documents unrelated to procurement', function () {
    it('recognizes a report made by Equilibra.gov without calling the model, even with the triage off', function () {
        $report = app(PdfRenderer::class)->render('<p>Qualquer conteúdo</p>');
        config(['equilibra.triage.enabled' => false]);

        $screening = app(DocumentScreener::class)->screen($report, 'relatorio.pdf');

        expect($screening->skip())->toBeTrue()
            ->and($screening->result->category)->toBe(TriageCategory::EquilibraReport)
            ->and($screening->result->method)->toBe('reconhecido_sem_ia')
            ->and($this->triage->calls)->toBe([]);
    });

    it('recognizes an older report by the heading of its first page', function () {
        $pdf = PdfFactory::withText(['EQUILIBRA.GOV · RELATÓRIO DO CONTRATO', 'Contrato 015/2024', str_repeat('Recomendação e rito ', 20)]);

        expect(DocumentScreener::isEquilibraReport($pdf))->toBeTrue()
            ->and(DocumentScreener::isEquilibraReport(PdfFactory::withText(['CONTRATO Nº 03/2026', str_repeat('Cláusula ', 40)])))->toBeFalse();
    });

    it('stores the report as skipped, with no cost, and extracts it only on demand', function () {
        $document = sendFile('relatorio-contrato-015-2024.pdf', content: app(PdfRenderer::class)->render('<h1>Equilibra.gov · Relatório do contrato</h1>'));

        expect($document->refresh()->extraction_status)->toBe(ExtractionStatus::SkippedByTriage)
            ->and($document->triage_category)->toBe(TriageCategory::EquilibraReport)
            ->and($document->triage_input_tokens)->toBe(0)
            ->and(Contract::count())->toBe(0);
    });

    it('skips a document unrelated to procurement', function () {
        $document = sendFile('curriculo-joao.pdf');

        expect($document->refresh()->extraction_status)->toBe(ExtractionStatus::SkippedByTriage)
            ->and($document->triage_category)->toBe(TriageCategory::NotProcurement)
            ->and(TriageCategory::NotProcurement->skip())->toBeTrue()
            ->and(TriageCategory::Other->skip())->toBeFalse();
    });
});
