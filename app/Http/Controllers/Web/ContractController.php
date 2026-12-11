<?php

namespace App\Http\Controllers\Web;

use App\Enums\ContractStatus;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Reports\ContractReportBuilder;
use App\Support\PdfRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContractController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ContractStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $contracts = Contract::query()
            ->with('supplier')
            ->withCount('documents')
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('number', 'like', "%{$term}%")
                ->orWhere('object', 'like', "%{$term}%")
                ->orWhereHas('supplier', fn (Builder $s) => $s->where('legal_name', 'like', "%{$term}%"))))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('web.contracts.index', ['contracts' => $contracts, 'filters' => $filters]);
    }

    /** Reviewed contract: the report of its latest analysis. A draft goes to the review. */
    public function show(Contract $contract, ContractReportBuilder $builder): View|RedirectResponse
    {
        if ($contract->isDraft()) {
            return redirect()->route('contracts.review', $contract);
        }

        $contract->load(['supplier', 'documents']);
        $report = $contract->analyses()->exists() ? $builder->build($contract) : null;

        return view('web.contracts.show', ['contract' => $contract, 'report' => $report]);
    }

    /** The full report as HTML (shown in the page) or PDF (?format=pdf). */
    public function report(Request $request, Contract $contract, ContractReportBuilder $builder, PdfRenderer $pdf): Response
    {
        $html = view('reports.contract', ['report' => $builder->build($contract)])->render();

        if ($request->query('format') !== 'pdf') {
            return response($html);
        }

        return response($pdf->render($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug('relatorio-contrato-'.($contract->number ?? $contract->id)).'.pdf"',
        ]);
    }

    /** New run of the engine (e.g. after new tax parameters); earlier runs are kept. */
    public function analyze(Request $request, Contract $contract, ContractAnalyzer $analyzer): RedirectResponse
    {
        if ($contract->isDraft()) {
            return redirect()->route('contracts.review', $contract)->with('error', 'Confira o rascunho antes de analisar.');
        }

        $analyzer->run($contract->load('supplier'), $request->user());

        return redirect()->route('contracts.show', $contract)->with('status', 'Análise refeita com os parâmetros atuais.');
    }
}
