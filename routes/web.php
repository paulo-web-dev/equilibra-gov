<?php

use App\Http\Controllers\Web\Admin\MunicipalParameterController;
use App\Http\Controllers\Web\Admin\PlatformDashboardController;
use App\Http\Controllers\Web\Admin\TaxParameterController;
use App\Http\Controllers\Web\Admin\TenantController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\ClaimController;
use App\Http\Controllers\Web\CompanyController;
use App\Http\Controllers\Web\ContractController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DocumentController;
use App\Http\Controllers\Web\GuideController;
use App\Http\Controllers\Web\ImpersonationController;
use App\Http\Controllers\Web\InvitationController;
use App\Http\Controllers\Web\OrganizationController;
use App\Http\Controllers\Web\PasswordController;
use App\Http\Controllers\Web\ReviewController;
use App\Http\Controllers\Web\TeamController;
use App\Models\ContractDocument;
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

    // Forgot password and invitation (the link sets the password).
    Route::get('/esqueci-a-senha', [PasswordController::class, 'request'])->name('password.request');
    Route::post('/esqueci-a-senha', [PasswordController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/redefinir-senha/{token}', [PasswordController::class, 'edit'])->name('password.reset');
    Route::post('/redefinir-senha', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
    Route::get('/convite/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/convite', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitation.accept');
});

Route::middleware('auth')->group(function () {
    Route::post('/sair', [AuthController::class, 'destroy'])->name('logout');
    // Back from "entrar como" to the ADM module (the session is the client user's meanwhile).
    Route::post('/entrar-como/encerrar', [ImpersonationController::class, 'stop'])->name('impersonation.stop');
    // Read by every profile, the platform's included (no client data).
    Route::get('/como-usar', [GuideController::class, 'help'])->name('help');
});

Route::middleware(['auth', 'tenant'])->group(function () {

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/carteira.pdf', [DashboardController::class, 'pdf'])->name('portfolio.pdf');
    Route::post('/guia/concluido', [GuideController::class, 'complete'])->name('onboarding.complete');

    Route::get('/contratos', [ContractController::class, 'index'])->name('contracts.index');
    Route::get('/contratos/{contract}', [ContractController::class, 'show'])->name('contracts.show');
    Route::get('/contratos/{contract}/relatorio', [ContractController::class, 'report'])->name('contracts.report');
    Route::post('/contratos/{contract}/analises', [ContractController::class, 'analyze'])->can('analyze', 'contract')->name('contracts.analyze');

    // Every profile opens the review (read only for the reader); changing it needs gestor or analista.
    Route::get('/contratos/{contract}/conferencia', [ReviewController::class, 'edit'])->name('contracts.review');
    Route::post('/contratos/{contract}/campos/{field}', [ReviewController::class, 'updateField'])->can('review', 'contract')->name('contracts.fields.update');
    Route::post('/contratos/{contract}/campos-alta-confianca', [ReviewController::class, 'confirmHighConfidence'])->can('review', 'contract')->name('contracts.fields.confirm-high');
    Route::post('/contratos/{contract}/enriquecer', [ReviewController::class, 'enrich'])->can('enrich', 'contract')->name('contracts.enrich');
    Route::post('/contratos/{contract}/conferir', [ReviewController::class, 'confirm'])->can('review', 'contract')->name('contracts.confirm');

    Route::get('/documentos', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('/documentos/enviar', [DocumentController::class, 'create'])->can('create', ContractDocument::class)->name('documents.create');
    Route::post('/documentos', [DocumentController::class, 'store'])->can('create', ContractDocument::class)->name('documents.store');
    Route::post('/documentos/{contractDocument}/extrair', [DocumentController::class, 'extract'])->can('extract', 'contractDocument')->name('documents.extract');
    Route::get('/documentos/{contractDocument}/arquivo', [DocumentController::class, 'file'])->name('documents.file');

    // Client manager: users and the client's own data, plan and use.
    Route::get('/usuarios', [TeamController::class, 'index'])->name('users.index');
    Route::post('/usuarios', [TeamController::class, 'invite'])->name('users.invite');
    Route::put('/usuarios/{member}/perfil', [TeamController::class, 'role'])->whereNumber('member')->name('users.role');
    Route::post('/usuarios/{member}/desativar', [TeamController::class, 'deactivate'])->whereNumber('member')->name('users.deactivate');
    Route::post('/usuarios/{member}/reativar', [TeamController::class, 'reactivate'])->whereNumber('member')->name('users.reactivate');
    Route::post('/usuarios/{member}/reenviar-convite', [TeamController::class, 'resend'])->whereNumber('member')->name('users.resend');
    Route::get('/meu-orgao', OrganizationController::class)->middleware('tenant_type:orgao_publico')->name('organization.show');

    // Business module (company clients only; 404 for a public body).
    Route::middleware('tenant_type:empresa')->group(function () {
        Route::get('/pleitos', [ClaimController::class, 'index'])->name('claims.index');
        Route::get('/contratos/{contract}/pleito/{kind}', [ClaimController::class, 'show'])->whereIn('kind', ['pedido', 'manifestacao'])->name('claims.show');
        Route::put('/contratos/{contract}/pleito/{kind}', [ClaimController::class, 'update'])->whereIn('kind', ['pedido', 'manifestacao'])->can('claim', 'contract')->name('claims.update');
        Route::put('/contratos/{contract}/pleito/{kind}/situacao', [ClaimController::class, 'status'])->whereIn('kind', ['pedido', 'manifestacao'])->can('claim', 'contract')->name('claims.status');
        Route::get('/contratos/{contract}/pleito/{kind}/documento', [ClaimController::class, 'document'])->whereIn('kind', ['pedido', 'manifestacao'])->name('claims.document');
        Route::put('/contratos/{contract}/dados-da-empresa', [ContractController::class, 'companyData'])->can('update', 'contract')->name('contracts.company-data');

        Route::get('/minha-empresa', [CompanyController::class, 'show'])->name('company.show');
        Route::put('/minha-empresa/regime', [CompanyController::class, 'regime'])->name('company.regime');
        Route::post('/minha-empresa/receita', [CompanyController::class, 'refresh'])->name('company.refresh');
        Route::post('/minha-empresa/refazer-analises', [CompanyController::class, 'reanalyze'])->name('company.reanalyze');
    });
});

// Platform (ADM module): super admin only, no tenant (403 for everyone else).
Route::middleware(['auth', 'super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', PlatformDashboardController::class)->name('dashboard');

    Route::get('/clientes', [TenantController::class, 'index'])->name('tenants.index');
    Route::get('/clientes/novo', [TenantController::class, 'create'])->name('tenants.create');
    Route::post('/clientes', [TenantController::class, 'store'])->name('tenants.store');
    Route::get('/clientes/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
    Route::get('/clientes/{tenant}/editar', [TenantController::class, 'edit'])->name('tenants.edit');
    Route::put('/clientes/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
    Route::post('/clientes/{tenant}/entrar-como', [TenantController::class, 'impersonate'])->name('tenants.impersonate');
    Route::post('/clientes/{tenant}/usuarios/{member}/reenviar-convite', [TenantController::class, 'resend'])->whereNumber('member')->name('tenants.resend');

    // Global parameters.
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
