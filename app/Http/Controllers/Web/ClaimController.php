<?php

namespace App\Http\Controllers\Web;

use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Tenant;
use App\Services\Claims\ClaimDocumentBuilder;
use App\Services\Claims\ClaimService;
use App\Services\Company\CompanyDashboardMetrics;
use App\Support\DocxWriter;
use App\Support\PdfRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Business module: the company's requests (art. 376) and replies to a
 * reduction (art. 375) — follow-up list, the filing page (editable texts,
 * status, proof checklist, preview) and the document in .docx or PDF.
 */
class ClaimController extends Controller
{
    public function __construct(
        private readonly ClaimService $claims,
        private readonly ClaimDocumentBuilder $documents,
    ) {}

    public function index(Request $request, CompanyDashboardMetrics $metrics): View
    {
        return view('web.claims.index', [
            'metrics' => $metrics->build(Tenant::query()->findOrFail($request->user()->tenant_id)),
        ]);
    }

    public function show(Contract $contract, string $kind): View|RedirectResponse
    {
        $claim = $this->claims->current($contract, $this->kind($kind));

        try {
            $document = $this->documents->build($claim);
        } catch (BusinessRuleViolation $e) {
            return redirect()->route('contracts.show', $contract)->with('error', $e->getMessage());
        }

        return view('web.claims.show', [
            'contract' => $contract,
            'claim' => $claim,
            'document' => $document,
            'deadlines' => $claim->exists ? $this->claims->deadlines($claim) : $this->claims->pendingDeadlines($contract, $claim->kind),
            'statuses' => ClaimStatus::cases(),
        ]);
    }

    public function update(Request $request, Contract $contract, string $kind): RedirectResponse
    {
        $kindEnum = $this->kind($kind);
        $data = $request->validate([
            'addressee' => ['nullable', 'string', 'max:255'],
            'contracting_party' => ['nullable', 'string', 'max:255'],
            'process_number' => ['nullable', 'string', 'max:100'],
            'place' => ['nullable', 'string', 'max:100'],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signatory_role' => ['nullable', 'string', 'max:255'],
            'signatory_document' => ['nullable', 'string', 'max:20'],
            'additional_arguments' => ['nullable', 'string', 'max:5000'],
            'provisional_adjustment' => ['nullable', Rule::in(['0', '1'])],
            'include_labor' => ['nullable', Rule::in(['0', '1'])],
            'notice_reference' => ['nullable', 'string', 'max:255'],
            'actual_materials_share' => ['nullable', 'string', 'max:20'],
            'credit_notes' => ['nullable', 'string', 'max:3000'],
            'notified_on' => ['nullable', 'date_format:Y-m-d'],
            'response_due_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'proofs_done' => ['nullable', 'array'],
            'proofs_done.*' => ['string', 'max:40'],
        ]);

        // Unchecked boxes are not sent: the form always posts the checklist.
        $data['proofs_done'] = $data['proofs_done'] ?? [];

        // Saved on the first PUT (opening the page never writes).
        $claim = $this->claims->open($contract, $kindEnum, $request->user());

        if ($claim->kind === ClaimKind::Request) {
            $data['provisional_adjustment'] = $request->boolean('provisional_adjustment') ? '1' : '0';
            $data['include_labor'] = $request->boolean('include_labor') ? '1' : '0';
        }

        try {
            $this->claims->updateFields($claim, $data, $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->withErrors($e->errors() ?: ['claim' => $e->getMessage()])->withInput();
        }

        return redirect()->route('claims.show', [$contract, $claim->kind->slug()])->with('status', 'Textos do documento salvos.');
    }

    public function status(Request $request, Contract $contract, string $kind): RedirectResponse
    {
        $kindEnum = $this->kind($kind);
        $data = $request->validateWithBag('status', [
            'status' => ['required', Rule::enum(ClaimStatus::class)],
            'filed_on' => ['nullable', 'date_format:Y-m-d'],
            'protocol_number' => ['nullable', 'string', 'max:100'],
            'decided_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $claim = $this->claims->open($contract, $kindEnum, $request->user());

        try {
            $this->claims->updateStatus($claim, $data, $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->withErrors($e->errors() ?: ['status' => $e->getMessage()], 'status')->withInput();
        }

        return redirect()->route('claims.show', [$contract, $claim->kind->slug()])->with('status', 'Situação atualizada: '.$claim->status->label().'.');
    }

    public function document(Request $request, Contract $contract, string $kind, DocxWriter $docx, PdfRenderer $pdf): Response|RedirectResponse
    {
        $claim = $this->claims->current($contract, $this->kind($kind));

        try {
            $document = $this->documents->build($claim);
        } catch (BusinessRuleViolation $e) {
            return redirect()->route('contracts.show', $contract)->with('error', $e->getMessage());
        }

        if ($request->query('formato') === 'pdf') {
            return response($pdf->render(view('claims.document', ['document' => $document])->render()), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$document['filename'].'.pdf"',
            ]);
        }

        return response($docx->render($document['title'], $document['blocks']), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.$document['filename'].'.docx"',
        ]);
    }

    private function kind(string $slug): ClaimKind
    {
        return ClaimKind::fromSlug($slug) ?? abort(404);
    }
}
