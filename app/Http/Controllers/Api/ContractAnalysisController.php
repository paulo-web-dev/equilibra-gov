<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AnalysisResource;
use App\Models\Contract;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Platform\PlanUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ContractAnalysisController extends Controller
{
    /** Latest run first; ?all=1 lists every run. */
    public function index(Request $request, Contract $contract): AnonymousResourceCollection
    {
        $query = $contract->analyses()->orderByDesc('id');

        if (! $request->boolean('all')) {
            $latest = $contract->analyses()->latest('id')->value('run_uuid');
            $query->where('run_uuid', $latest);
        }

        return AnalysisResource::collection($query->get());
    }

    /** Reruns the engine (e.g. after new tax parameters); earlier runs are kept. */
    public function store(Request $request, Contract $contract, ContractAnalyzer $analyzer, PlanUsage $plan): JsonResponse
    {
        $plan->ensureCanAnalyze($contract);

        return AnalysisResource::collection($analyzer->run($contract->load('supplier'), $request->user()))
            ->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
