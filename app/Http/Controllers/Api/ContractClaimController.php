<?php

namespace App\Http\Controllers\Api;

use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ContractorClaim;
use App\Services\Claims\ClaimDocumentBuilder;
use App\Services\Claims\ClaimService;
use App\Support\DocxWriter;
use App\Support\PdfRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Business module (company clients): the request (pedido_reequilibrio) or
 * the reply (manifestacao_reducao) of a contract — texts, follow-up,
 * deadlines and the document (?format=json|docx|pdf).
 */
class ContractClaimController extends Controller
{
    public function __construct(
        private readonly ClaimService $claims,
        private readonly ClaimDocumentBuilder $documents,
    ) {}

    public function show(Contract $contract, string $kind): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->claims->current($contract, $this->kind($kind)))]);
    }

    public function update(Request $request, Contract $contract, string $kind): JsonResponse
    {
        $data = $request->validate([
            'fields' => ['sometimes', 'array'],
            'fields.*' => ['nullable'],
            'notified_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'response_due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'status' => ['sometimes', Rule::enum(ClaimStatus::class)],
            'filed_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'protocol_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'decided_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $claim = $this->claims->open($contract, $this->kind($kind), $request->user());
        $texts = [...($data['fields'] ?? []), ...array_intersect_key($data, array_flip(['notified_on', 'response_due_on', 'notes']))];

        if ($texts !== []) {
            $this->claims->updateFields($claim, $texts, $request->user());
        }

        if (isset($data['status'])) {
            $this->claims->updateStatus($claim, array_intersect_key($data, array_flip(['status', 'filed_on', 'protocol_number', 'decided_on', 'note'])), $request->user());
        }

        return response()->json(['data' => $this->payload($claim->refresh())]);
    }

    public function document(Request $request, Contract $contract, string $kind, DocxWriter $docx, PdfRenderer $pdf): Response|JsonResponse
    {
        $document = $this->documents->build($this->claims->current($contract, $this->kind($kind)));
        $format = $request->query('format', 'json');

        return match ($format) {
            'docx' => response($docx->render($document['title'], $document['blocks']), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Content-Disposition' => 'attachment; filename="'.$document['filename'].'.docx"',
            ]),
            'pdf' => response($pdf->render(view('claims.document', ['document' => $document])->render()), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$document['filename'].'.pdf"',
            ]),
            default => response()->json(['data' => $document]),
        };
    }

    /** @return array<string, mixed> */
    private function payload(ContractorClaim $claim): array
    {
        return [
            'id' => $claim->exists ? $claim->id : null,
            'contract_id' => $claim->contract_id,
            'kind' => $claim->kind->value,
            'kind_label' => $claim->kind->label(),
            'status' => $claim->status->value,
            'status_label' => $claim->status->label(),
            'fields' => $claim->fields,
            'notified_on' => $claim->notified_on?->toDateString(),
            'response_due_on' => $claim->response_due_on?->toDateString(),
            'filed_on' => $claim->filed_on?->toDateString(),
            'protocol_number' => $claim->protocol_number,
            'decided_on' => $claim->decided_on?->toDateString(),
            'notes' => $claim->notes,
            'history' => $claim->history,
            'deadlines' => array_map(fn ($d) => $d->toArray(), $claim->exists ? $this->claims->deadlines($claim) : $this->claims->pendingDeadlines(Contract::query()->findOrFail($claim->contract_id), $claim->kind)),
        ];
    }

    private function kind(string $kind): ClaimKind
    {
        return ClaimKind::fromSlug($kind) ?? abort(404);
    }
}
