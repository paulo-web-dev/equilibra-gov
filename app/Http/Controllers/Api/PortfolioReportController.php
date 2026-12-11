<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Reports\PortfolioReportBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Every contract of the public body, grouped by what to do and ordered by impact. */
class PortfolioReportController extends Controller
{
    use ReportResponse;

    public function __invoke(Request $request, PortfolioReportBuilder $builder): JsonResponse|Response
    {
        $tenant = Tenant::findOrFail($request->user()->tenant_id);

        return $this->reportResponse($request, $builder->build($tenant), 'reports.portfolio', 'carteira-'.$tenant->legal_name);
    }
}
