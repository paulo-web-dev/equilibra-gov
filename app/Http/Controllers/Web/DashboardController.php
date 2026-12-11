<?php

namespace App\Http\Controllers\Web;

use App\Enums\ContractStatus;
use App\Enums\ExtractionStatus;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Services\Reports\PortfolioReportBuilder;
use App\Support\PdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Home: the public body's portfolio, grouped by what to do, plus the work in progress. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, PortfolioReportBuilder $builder): View
    {
        return view('web.dashboard', [
            'portfolio' => $builder->build($this->tenant($request)),
            'drafts' => Contract::query()->where('status', ContractStatus::Draft)->count(),
            'processing' => ContractDocument::query()->whereIn('extraction_status', [ExtractionStatus::Pending, ExtractionStatus::Processing, ExtractionStatus::Batched])->count(),
        ]);
    }

    public function pdf(Request $request, PortfolioReportBuilder $builder, PdfRenderer $pdf): Response
    {
        $tenant = $this->tenant($request);
        $html = view('reports.portfolio', ['report' => $builder->build($tenant)])->render();

        return response($pdf->render($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug('carteira-'.$tenant->legal_name).'.pdf"',
        ]);
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::findOrFail($request->user()->tenant_id);
    }
}
