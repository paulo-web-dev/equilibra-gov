<?php

use App\Http\Controllers\Api\AccessTokenController;
use App\Http\Controllers\Api\ContractAnalysisController;
use App\Http\Controllers\Api\ContractClaimController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\ContractDocumentController;
use App\Http\Controllers\Api\ContractEnrichmentController;
use App\Http\Controllers\Api\ContractFieldController;
use App\Http\Controllers\Api\ContractReportController;
use App\Http\Controllers\Api\ContractReviewController;
use App\Http\Controllers\Api\PortfolioReportController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Resources\UserResource;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/auth/tokens', [AccessTokenController::class, 'store'])
    ->middleware('throttle:auth-token')
    ->name('api.auth.tokens.store');

/*
| Every tenant-facing endpoint goes inside this group: Sanctum authenticates,
| then "tenant" binds the user's tenant to the request (TenantContext).
*/
Route::middleware(['auth:sanctum', 'tenant'])->name('api.')->group(function () {
    Route::delete('/auth/tokens/current', [AccessTokenController::class, 'destroy'])
        ->name('auth.tokens.destroy');

    Route::get('/me', fn (Request $request) => UserResource::make($request->user()->load('tenant')))
        ->name('me');

    // Profiles (policies): every user of the client reads; gestor and analista change;
    // a suspended or expired subscription only reads.
    Route::apiResource('suppliers', SupplierController::class)
        ->middlewareFor('store', 'can:create,'.Supplier::class)
        ->middlewareFor('update', 'can:update,supplier')
        ->middlewareFor('destroy', 'can:delete,supplier');
    Route::apiResource('contracts', ContractController::class)
        ->middlewareFor('store', 'can:create,'.Contract::class)
        ->middlewareFor('update', 'can:update,contract')
        ->middlewareFor('destroy', 'can:delete,contract');

    // Upload → AI extraction (queued) → draft → field review → reviewed → analyses.
    Route::get('/contract-documents', [ContractDocumentController::class, 'index'])->name('contract-documents.index');
    Route::post('/contract-documents', [ContractDocumentController::class, 'store'])->can('create', ContractDocument::class)->name('contract-documents.store');
    Route::get('/contract-documents/{contractDocument}', [ContractDocumentController::class, 'show'])->name('contract-documents.show');
    Route::post('/contract-documents/{contractDocument}/extract', [ContractDocumentController::class, 'extract'])->can('extract', 'contractDocument')->name('contract-documents.extract');
    Route::get('/contract-documents/{contractDocument}/file', [ContractDocumentController::class, 'file'])->name('contract-documents.file');

    Route::get('/contracts/{contract}/fields', [ContractFieldController::class, 'index'])->name('contracts.fields.index');
    Route::patch('/contracts/{contract}/fields/{field}', [ContractFieldController::class, 'update'])->can('review', 'contract')->name('contracts.fields.update');
    Route::post('/contracts/{contract}/enrich', ContractEnrichmentController::class)->can('enrich', 'contract')->name('contracts.enrich');
    Route::post('/contracts/{contract}/review', ContractReviewController::class)->can('review', 'contract')->name('contracts.review');
    Route::get('/contracts/{contract}/analyses', [ContractAnalysisController::class, 'index'])->name('contracts.analyses.index');
    Route::post('/contracts/{contract}/analyses', [ContractAnalysisController::class, 'store'])->can('analyze', 'contract')->name('contracts.analyses.store');

    // Reports from the latest analysis (?format=json|pdf).
    Route::get('/contracts/{contract}/report', ContractReportController::class)->name('contracts.report');
    Route::get('/reports/portfolio', PortfolioReportController::class)->name('reports.portfolio');

    // Business module (company clients only): request (art. 376) or reply (art. 375) of a contract.
    Route::middleware('tenant_type:empresa')->group(function () {
        $kinds = ['pedido_reequilibrio', 'manifestacao_reducao', 'pedido', 'manifestacao'];
        Route::get('/contracts/{contract}/claims/{kind}', [ContractClaimController::class, 'show'])->whereIn('kind', $kinds)->name('contracts.claims.show');
        Route::patch('/contracts/{contract}/claims/{kind}', [ContractClaimController::class, 'update'])->whereIn('kind', $kinds)->can('claim', 'contract')->name('contracts.claims.update');
        Route::get('/contracts/{contract}/claims/{kind}/document', [ContractClaimController::class, 'document'])->whereIn('kind', $kinds)->name('contracts.claims.document');
    });
});
