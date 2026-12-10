<?php

use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Every tenant-facing endpoint goes inside this group: Sanctum authenticates,
| then "tenant" binds the user's tenant to the request (TenantContext).
*/
Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/me', fn (Request $request) => UserResource::make($request->user()->load('tenant')))
        ->name('api.me');
});
