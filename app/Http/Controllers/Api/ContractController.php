<?php

namespace App\Http\Controllers\Api;

use App\Enums\ContractCategory;
use App\Enums\ContractStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\ContractRequest;
use App\Http\Resources\ContractResource;
use App\Models\Contract;
use App\Models\Tenant;
use App\Services\Platform\PlanUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ContractController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'supplier_id' => ['nullable', 'integer'],
            'category' => ['nullable', Rule::enum(ContractCategory::class)],
            'status' => ['nullable', Rule::enum(ContractStatus::class)],
            'active_on' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));

        $contracts = Contract::query()
            ->with('supplier')
            ->when($filters['supplier_id'] ?? null, fn (Builder $q, $id) => $q->where('supplier_id', $id))
            ->when($filters['category'] ?? null, fn (Builder $q, $category) => $q->where('category', $category))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['active_on'] ?? null, fn (Builder $q, $date) => $q->activeOn($date))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('number', "%{$search}%")
                ->orWhereLike('procurement_process', "%{$search}%")
                ->orWhereLike('object', "%{$search}%")))
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return ContractResource::collection($contracts);
    }

    public function store(ContractRequest $request, PlanUsage $plans): JsonResponse
    {
        $plans->ensureCanAddContract(Tenant::query()->findOrFail($request->user()->tenant_id));
        $contract = Contract::create($request->validated());

        return ContractResource::make($contract->load('supplier'))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Contract $contract): ContractResource
    {
        return ContractResource::make($contract->load('supplier'));
    }

    public function update(ContractRequest $request, Contract $contract): ContractResource
    {
        if ($contract->isDraft()) {
            throw new BusinessRuleViolation('Contrato em rascunho: confira os campos extraídos em /contracts/{id}/fields e marque como conferido.');
        }

        $contract->update($request->validated());

        return ContractResource::make($contract->load('supplier'));
    }

    public function destroy(Contract $contract): Response
    {
        if ($contract->documents()->exists()) {
            throw new BusinessRuleViolation('O contrato tem documentos enviados e não pode ser excluído.');
        }

        $contract->delete();

        return response()->noContent();
    }
}
