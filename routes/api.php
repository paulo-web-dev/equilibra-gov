<?php

use App\Http\Controllers\Api\AccessTokenController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Resources\UserResource;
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

    Route::apiResource('suppliers', SupplierController::class);
    Route::apiResource('contracts', ContractController::class);
});
