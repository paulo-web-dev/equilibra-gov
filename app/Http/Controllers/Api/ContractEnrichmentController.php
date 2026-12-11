<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Resources\ContractResource;
use App\Models\Contract;
use App\Services\Contracts\ContractEnricher;
use Illuminate\Http\Request;

/**
 * Runs the enrichment of a draft again (e.g. after the Receita was
 * unavailable). ?fresh=1 skips the CNPJ cache.
 */
class ContractEnrichmentController extends Controller
{
    public function __invoke(Request $request, Contract $contract, ContractEnricher $enricher): ContractResource
    {
        if (! $contract->isDraft()) {
            throw new BusinessRuleViolation('O enriquecimento automático só roda em contratos em rascunho.');
        }

        $enricher->enrich($contract, fresh: $request->boolean('fresh'));

        return ContractResource::make($contract->refresh()->load('supplier'));
    }
}
