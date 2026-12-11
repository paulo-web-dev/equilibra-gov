<?php

use App\Http\Controllers\Web\Admin\MunicipalParameterController;
use App\Http\Controllers\Web\Admin\TaxParameterController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\ContractController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DocumentController;
use App\Http\Controllers\Web\GuideController;
use App\Http\Controllers\Web\ReviewController;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/*
| Web interface (Blade, session auth). Same services as the API; the tenant
| middleware binds the user's tenant before route-model binding, so a record
| of another tenant is a 404 here too.
*/

Route::middleware('guest')->group(function () {
    Route::get('/entrar', [AuthController::class, 'create'])->name('login');
    Route::post('/entrar', [AuthController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::post('/sair', [AuthController::class, 'destroy'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/carteira.pdf', [DashboardController::class, 'pdf'])->name('portfolio.pdf');
    Route::get('/como-usar', [GuideController::class, 'help'])->name('help');
    Route::post('/guia/concluido', [GuideController::class, 'complete'])->name('onboarding.complete');

    Route::get('/contratos', [ContractController::class, 'index'])->name('contracts.index');
    Route::get('/contratos/{contract}', [ContractController::class, 'show'])->name('contracts.show');
    Route::get('/contratos/{contract}/relatorio', [ContractController::class, 'report'])->name('contracts.report');
    Route::post('/contratos/{contract}/analises', [ContractController::class, 'analyze'])->name('contracts.analyze');

    Route::get('/contratos/{contract}/conferencia', [ReviewController::class, 'edit'])->name('contracts.review');
    Route::post('/contratos/{contract}/campos/{field}', [ReviewController::class, 'updateField'])->name('contracts.fields.update');
    Route::post('/contratos/{contract}/campos-alta-confianca', [ReviewController::class, 'confirmHighConfidence'])->name('contracts.fields.confirm-high');
    Route::post('/contratos/{contract}/enriquecer', [ReviewController::class, 'enrich'])->name('contracts.enrich');
    Route::post('/contratos/{contract}/conferir', [ReviewController::class, 'confirm'])->name('contracts.confirm');

    Route::get('/documentos', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('/documentos/enviar', [DocumentController::class, 'create'])->name('documents.create');
    Route::post('/documentos', [DocumentController::class, 'store'])->name('documents.store');
    Route::post('/documentos/{contractDocument}/extrair', [DocumentController::class, 'extract'])->name('documents.extract');
    Route::get('/documentos/{contractDocument}/arquivo', [DocumentController::class, 'file'])->name('documents.file');
});

// Global parameters: admin profile only (403 for everyone else).
Route::middleware(['auth', 'tenant', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/parametros-tributarios', [TaxParameterController::class, 'index'])->name('tax.index');
    Route::get('/parametros-tributarios/novo', [TaxParameterController::class, 'create'])->name('tax.create');
    Route::post('/parametros-tributarios', [TaxParameterController::class, 'store'])->name('tax.store');
    Route::get('/parametros-tributarios/{taxParameter}', [TaxParameterController::class, 'edit'])->name('tax.edit');
    Route::put('/parametros-tributarios/{taxParameter}', [TaxParameterController::class, 'update'])->name('tax.update');
    Route::post('/parametros-tributarios/{taxParameter}/refazer-analises', [TaxParameterController::class, 'rerun'])->name('tax.rerun');

    Route::get('/parametros-municipais', [MunicipalParameterController::class, 'index'])->name('municipal.index');
    Route::get('/parametros-municipais/novo', [MunicipalParameterController::class, 'create'])->name('municipal.create');
    Route::post('/parametros-municipais', [MunicipalParameterController::class, 'store'])->name('municipal.store');
    Route::get('/parametros-municipais/{municipalParameter}', [MunicipalParameterController::class, 'edit'])->name('municipal.edit');
    Route::put('/parametros-municipais/{municipalParameter}', [MunicipalParameterController::class, 'update'])->name('municipal.update');
    Route::post('/parametros-municipais/{municipalParameter}/refazer-analises', [MunicipalParameterController::class, 'rerun'])->name('municipal.rerun');
});

// Livewire updates run the components' queries: same session and tenant
// middleware as the pages (without the tenant the scope fails closed).
Livewire::setUpdateRoute(fn ($handle) => Route::post('/livewire/update', $handle)->middleware(['auth', 'tenant']));
