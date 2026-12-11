<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Services\Reports\ContractReportBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Point-by-point report of a reviewed contract, from its latest analysis. */
class ContractReportController extends Controller
{
    use ReportResponse;

    public function __invoke(Request $request, Contract $contract, ContractReportBuilder $builder): JsonResponse|Response
    {
        $report = $builder->build($contract);

        return $this->reportResponse($request, $report, 'reports.contract', 'relatorio-contrato-'.($contract->number ?? $contract->id));
    }
}
