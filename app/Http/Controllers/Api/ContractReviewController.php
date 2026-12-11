<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AnalysisResource;
use App\Http\Resources\ContractResource;
use App\Models\Contract;
use App\Services\Contracts\ContractReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Marks a draft as reviewed ("conferido") and returns the contract with the
 * analyses the engine produced right away.
 */
class ContractReviewController extends Controller
{
    public function __invoke(Request $request, Contract $contract, ContractReview $review): JsonResponse
    {
        $analyses = $review->confirm($contract, $request->user());

        return response()->json([
            'data' => [
                'contract' => ContractResource::make($contract->load('supplier')),
                'analyses' => AnalysisResource::collection($analyses),
            ],
        ]);
    }
}
