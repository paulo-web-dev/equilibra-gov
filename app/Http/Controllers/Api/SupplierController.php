<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Support\Cnpj;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SupplierController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $search = trim((string) $request->query('search'));

        $suppliers = Supplier::query()
            ->withCount('contracts')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('legal_name', "%{$search}%")
                ->orWhereLike('trade_name', "%{$search}%")
                ->when(Cnpj::normalize($search) !== '', fn (Builder $q) => $q->orWhereLike('cnpj', '%'.Cnpj::normalize($search).'%'))))
            ->orderBy('legal_name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return SupplierResource::collection($suppliers);
    }

    public function store(SupplierRequest $request): JsonResponse
    {
        $supplier = Supplier::create($request->supplierAttributes());

        return SupplierResource::make($supplier)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Supplier $supplier): SupplierResource
    {
        return SupplierResource::make($supplier->loadCount('contracts'));
    }

    public function update(SupplierRequest $request, Supplier $supplier): SupplierResource
    {
        $supplier->update($request->supplierAttributes());

        return SupplierResource::make($supplier->loadCount('contracts'));
    }

    public function destroy(Supplier $supplier): Response
    {
        abort_if(
            $supplier->contracts()->exists(),
            Response::HTTP_CONFLICT,
            'Fornecedor possui contratos cadastrados e não pode ser excluído.',
        );

        $supplier->delete();

        return response()->noContent();
    }
}
