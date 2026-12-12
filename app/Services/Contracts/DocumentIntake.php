<?php

namespace App\Services\Contracts;

use App\Enums\ContractStatus;
use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Jobs\ExtractContractDocument;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\PlanUsage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores an uploaded PDF in the tenant's private folder and queues its
 * extraction. The same file (SHA-256) is accepted once per tenant.
 */
final class DocumentIntake
{
    public function __construct(
        private readonly string $disk,
        private readonly string $queue,
        private readonly PlanUsage $plans,
    ) {}

    /**
     * @param  DocumentType|null  $type  null = identified by the AI
     * @param  bool  $queue  false when the caller extracts right away (CLI)
     * @param  bool  $force  extract even if the triage says it has no contract data
     */
    public function receive(UploadedFile $file, ?DocumentType $type, User $user, ?Contract $contract = null, bool $queue = true, bool $force = false): ContractDocument
    {
        $hash = hash_file('sha256', $file->getRealPath());

        $this->assertNotDuplicate($hash);

        // Without a contract, the extraction opens a new draft: it counts against the plan.
        if ($contract === null && $user->tenant_id !== null) {
            $this->plans->ensureCanAddContract(Tenant::query()->findOrFail($user->tenant_id));
        }

        $tenantId = $user->tenant_id;
        $path = Storage::disk($this->disk)->putFileAs(
            ContractDocument::directoryFor($tenantId),
            $file,
            Str::uuid()->toString().'.pdf',
        );

        $status = $contract !== null && $contract->status === ContractStatus::Reviewed
            ? ExtractionStatus::Skipped
            : ExtractionStatus::Pending;

        try {
            $document = ContractDocument::create([
                'contract_id' => $contract?->id,
                'uploaded_by' => $user->id,
                'type' => $type,
                'type_source' => $type === null ? 'ia' : 'usuario',
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'disk' => $this->disk,
                'path' => $path,
                'size' => $file->getSize(),
                'mime_type' => $file->getMimeType() ?? 'application/pdf',
                'sha256' => $hash,
                'extraction_status' => $status,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Same file uploaded concurrently: keep the first one.
            Storage::disk($this->disk)->delete($path);
            $this->assertNotDuplicate($hash);
            throw new BusinessRuleViolation('Este arquivo já foi enviado.');
        }

        if ($queue && $status === ExtractionStatus::Pending) {
            ExtractContractDocument::dispatch($tenantId, $document->id, $force)->onQueue($this->queue);
        }

        return $document;
    }

    private function assertNotDuplicate(string $hash): void
    {
        $existing = ContractDocument::query()->where('sha256', $hash)->first();

        if ($existing !== null) {
            throw new BusinessRuleViolation(
                'Este arquivo já foi enviado (mesmo conteúdo, SHA-256 idêntico).',
                409,
                ['existing_document_id' => $existing->id, 'contract_id' => $existing->contract_id],
            );
        }
    }
}
