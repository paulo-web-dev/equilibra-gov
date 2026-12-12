<?php

namespace App\Http\Controllers\Web;

use App\Enums\ContractStatus;
use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\WebDocumentUploadRequest;
use App\Jobs\ExtractContractDocument;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Services\Contracts\DocumentIntake;
use App\Services\Platform\PlanUsage;
use App\Support\UploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    /** The list (and its polling while extractions run) lives in the DocumentsTable component. */
    public function index(): View
    {
        return view('web.documents.index');
    }

    public function create(Request $request): View
    {
        return view('web.documents.create', [
            'types' => DocumentType::cases(),
            'drafts' => Contract::query()->where('status', ContractStatus::Draft)->orderByDesc('id')->get(),
            'selectedContract' => $request->integer('contrato') ?: null,
            'tooLarge' => $request->query('erro') === 'tamanho' ? UploadLimits::tooLargeMessage() : null,
            'perFileBytes' => UploadLimits::perFileBytes(),
            'perRequestBytes' => UploadLimits::perRequestBytes(),
        ]);
    }

    /**
     * Several files at once. Each one goes through the same intake as the API.
     * Several files without a draft chosen open one empty draft first, so the
     * extractions (which run later, in the queue) consolidate into it.
     */
    public function store(WebDocumentUploadRequest $request, DocumentIntake $intake, PlanUsage $plans): RedirectResponse
    {
        $type = $request->filled('type') ? DocumentType::from($request->input('type')) : null;
        $contract = $request->filled('contract_id') ? Contract::findOrFail($request->integer('contract_id')) : null;
        $accepted = [];
        $opened = null;

        if ($contract === null && count($request->file('files')) > 1) {
            try {
                $plans->ensureCanAddContract(Tenant::query()->findOrFail($request->user()->tenant_id));
            } catch (BusinessRuleViolation $e) {
                return redirect()->route('documents.create')->with('error', $e->getMessage());
            }

            $contract = new Contract;
            $contract->status = ContractStatus::Draft; // not mass assignable
            $contract->save();
            $opened = $contract;
        }

        $refused = [];

        foreach ($request->file('files') as $file) {
            try {
                $intake->receive($file, $type, $request->user(), $contract, force: $request->boolean('force'));
                $accepted[] = $file->getClientOriginalName();
            } catch (BusinessRuleViolation $e) {
                $refused[] = $file->getClientOriginalName().': '.$e->getMessage();
            }
        }

        // Every file refused (duplicates): the draft opened for them has nothing.
        if ($accepted === [] && $opened !== null) {
            $opened->delete();
        }

        $redirect = redirect()->route('documents.index');

        if ($accepted !== []) {
            $redirect->with('status', count($accepted) === 1
                ? "Documento recebido: {$accepted[0]}. A extração roda em segundo plano."
                : count($accepted).' documentos recebidos. A extração roda em segundo plano.');
        }

        return $refused === [] ? $redirect : $redirect->with('refused', $refused);
    }

    /** Extracts a document the triage skipped (or whose extraction failed). */
    public function extract(ContractDocument $contractDocument): RedirectResponse
    {
        if (! in_array($contractDocument->extraction_status, [ExtractionStatus::SkippedByTriage, ExtractionStatus::Failed], true)) {
            return back()->with('error', 'Só documentos pulados na triagem ou com extração falha podem ser extraídos de novo.');
        }

        $contractDocument->update(['extraction_status' => ExtractionStatus::Pending, 'extraction_error' => null]);
        ExtractContractDocument::dispatch($contractDocument->tenant_id, $contractDocument->id, force: true)
            ->onQueue(config('equilibra.extraction.queue'));

        return back()->with('status', "Extração de {$contractDocument->original_name} enviada para a fila.");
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
