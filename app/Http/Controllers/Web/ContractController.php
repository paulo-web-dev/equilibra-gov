<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Services\Company\ContractCompanyData;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Platform\PlanUsage;
use App\Services\Reports\ContractReportBuilder;
use App\Support\PdfRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ContractController extends Controller
{
    /** Search, filters and pagination live in the ContractsTable component. */
    public function index(): View
    {
        return view('web.contracts.index');
    }

    /** Reviewed contract: the report of its latest analysis. A draft goes to the review. */
    public function show(Contract $contract, ContractReportBuilder $builder, ContractAnalyzer $analyzer): View|RedirectResponse
    {
        if ($contract->isDraft()) {
            return redirect()->route('contracts.review', $contract);
        }

        $contract->load(['supplier', 'documents']);
        $report = $contract->analyses()->exists() ? $builder->build($contract) : null;

        return view('web.contracts.show', ['contract' => $contract, 'report' => $report, 'stale' => $analyzer->staleness($contract)]);
    }

    /** The full report as HTML (shown in the page) or PDF (?format=pdf). */
    public function report(Request $request, Contract $contract, ContractReportBuilder $builder, PdfRenderer $pdf): Response
    {
        $html = view('reports.contract', ['report' => $builder->build($contract)])->render();
        // Last step of the progress checklist on the dashboard.
        $request->user()->tenant()->whereNull('first_report_viewed_at')->update(['first_report_viewed_at' => now()]);

        if ($request->query('format') !== 'pdf') {
            return response($html);
        }

        return response($pdf->render($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug('relatorio-contrato-'.($contract->number ?? $contract->id)).'.pdf"',
        ]);
    }

    /** New run of the engine (e.g. after new tax parameters); earlier runs are kept. */
    public function analyze(Request $request, Contract $contract, ContractAnalyzer $analyzer, PlanUsage $plan): RedirectResponse
    {
        if ($contract->isDraft()) {
            return redirect()->route('contracts.review', $contract)->with('error', 'Confira o rascunho antes de analisar.');
        }

        try {
            $plan->ensureCanAnalyze($contract);
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        $analyzer->run($contract->load('supplier'), $request->user());

        return redirect()->to(route('contracts.show', $contract).'#veredito')
            ->with('status', 'Análise refeita com os parâmetros atuais.')
            ->with('just_analyzed', true);
    }

    /** Business module: contracting body, employees and the PIS/Cofins regime of the revenue. */
    public function companyData(Request $request, Contract $contract, ContractCompanyData $data): RedirectResponse
    {
        $input = $request->validate([
            'contracting_party_name' => ['nullable', 'string', 'max:255'],
            'contracting_party_cnpj' => ['nullable', 'string', 'max:20'],
            'employee_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'real_profit_cumulative_revenue' => ['nullable', 'in:0,1'],
        ]);

        try {
            $changed = $data->update($contract, $input);
        } catch (BusinessRuleViolation $e) {
            return back()->withErrors($e->errors() ?: ['company_data' => $e->getMessage()], 'companyData')->withInput();
        }

        // When the change moves the engine's inputs, the page shows "Refazer análise" in evidence.
        return redirect()->route('contracts.show', $contract)->with('status', $changed
            ? 'Dados salvos. Eles mudam o cálculo: refaça a análise para atualizar o resultado.'
            : 'Dados salvos.');
    }
}
