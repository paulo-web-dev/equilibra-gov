<?php

namespace App\Http\Controllers\Api;

use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ContractDocumentRequest;
use App\Http\Resources\ContractDocumentResource;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Services\Contracts\DocumentIntake;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractDocumentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'contract_id' => ['nullable', 'integer'],
            'extraction_status' => ['nullable', Rule::enum(ExtractionStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $documents = ContractDocument::query()
            ->when($filters['contract_id'] ?? null, fn (Builder $q, $id) => $q->where('contract_id', $id))
            ->when($filters['extraction_status'] ?? null, fn (Builder $q, $s) => $q->where('extraction_status', $s))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return ContractDocumentResource::collection($documents);
    }

    /** 202: stored and queued for extraction (or stored only, if the contract is already reviewed). */
    public function store(ContractDocumentRequest $request, DocumentIntake $intake): JsonResponse
    {
        $contract = $request->filled('contract_id') ? Contract::findOrFail($request->integer('contract_id')) : null;

        $document = $intake->receive(
            $request->file('file'),
            $request->filled('type') ? DocumentType::from($request->input('type')) : null,
            $request->user(),
            $contract,
        );

        return ContractDocumentResource::make($document)->response()->setStatusCode(Response::HTTP_ACCEPTED);
    }

    public function show(ContractDocument $contractDocument): ContractDocumentResource
    {
        return ContractDocumentResource::make($contractDocument);
    }

    public function file(ContractDocument $contractDocument): StreamedResponse
    {
        return Storage::disk($contractDocument->disk)->download(
            $contractDocument->path,
            $contractDocument->original_name,
            ['Content-Type' => 'application/pdf'],
        );
    }
}
