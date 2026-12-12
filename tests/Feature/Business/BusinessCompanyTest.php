<?php

use App\Domain\Extraction\ContractExtractor;
use App\Enums\AuditAction;
use App\Enums\SubscriptionPlan;
use App\Enums\TaxRegime;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;
use Tests\Support\PdfFactory;

/*
| Business module: "Minha empresa" (Receita via BrasilAPI with CNAE,
| regime informed by the company and applied to its own CNPJ), the company
| plans (contracts registered as the limit), the ADM registration and the
| menu and the guide by type of client.
*/

beforeEach(function () {
    $this->seed(TaxParameterSeeder::class);
    $this->company = Tenant::factory()->company()->create(['cnpj' => '11222333000181', 'legal_name' => 'Limpa Bem Serviços Ltda.']);
    $this->manager = User::factory()->manager()->for($this->company)->create();
    $this->analyst = User::factory()->analyst()->for($this->company)->create();
});

it('updates the company from the Receita Federal (CNAE, Simples/MEI, ECF) and audits it', function () {
    BrasilApiFake::answer(BrasilApiFake::company());
    signIn($this->manager);

    $this->post('/minha-empresa/receita')->assertRedirect('/minha-empresa')->assertSessionHas('status', 'Dados da Receita Federal atualizados.');

    $company = $this->company->refresh();
    expect($company->cnae_code)->toBe('8121400')
        ->and($company->cnae_description)->toBe('Limpeza em prédios e em domicílios')
        ->and($company->registry['simples']['opted'])->toBeFalse()
        ->and($company->registry['declared_taxation'])->not->toBeEmpty();

    $this->get('/minha-empresa')->assertOk()
        ->assertSee('8121-4/00')
        ->assertSee('Limpeza em prédios e em domicílios')
        ->assertSee('não optante')
        ->assertSee('lucro real');

    BrasilApiFake::answer(500);
    $this->post('/minha-empresa/receita?fresh=1')->assertRedirect('/minha-empresa');
    expect(app(TenantContext::class)->runAs($this->company, fn () => AuditLog::query()->where('action', AuditAction::CompanyProfileUpdated)->count()))->toBeGreaterThanOrEqual(1);
});

it('applies the regime informed by the company to its own CNPJ', function () {
    signIn($this->manager);

    $this->put('/minha-empresa/regime', ['tax_regime' => 'lucro_real'])->assertRedirect('/minha-empresa')->assertSessionHas('status');

    expect($this->company->refresh()->tax_regime)->toBe(TaxRegime::RealProfit);
    $own = app(TenantContext::class)->runAs($this->company, fn () => Supplier::query()->where('cnpj', '11222333000181')->sole());
    expect($own->tax_regime)->toBe(TaxRegime::RealProfit);

    $this->put('/minha-empresa/regime', ['tax_regime' => 'inexistente'])->assertSessionHasErrors('tax_regime');
    $this->get('/minha-empresa')->assertSee('Lucro real');
});

it('keeps "Minha empresa" to the manager, like "Meu órgão"', function () {
    signIn($this->analyst);
    $this->get('/minha-empresa')->assertForbidden();
    $this->get('/')->assertOk()->assertDontSee('href="'.url('/minha-empresa').'"', false);
    $this->put('/minha-empresa/regime', ['tax_regime' => 'lucro_real'])->assertForbidden();
    $this->post('/minha-empresa/receita')->assertForbidden();
    expect($this->company->refresh()->tax_regime)->toBeNull();
});

it('limits the contracts of the free plan (drafts and pending uploads included), on the web and the API', function () {
    Storage::fake('local');
    app()->instance(ContractExtractor::class, new FakeContractExtractor);
    $this->company->forceFill(['plan' => SubscriptionPlan::CompanyFree, ...SubscriptionPlan::CompanyFree->defaultLimits()])->save();
    expect($this->company->max_contracts)->toBe(1);

    signIn($this->manager);
    $this->post('/documentos', ['files' => [UploadedFile::fake()->createWithContent('contrato.pdf', PdfFactory::withText(['Contrato 1']))]])->assertRedirect();
    expect(app(TenantContext::class)->runAs($this->company, fn () => Contract::query()->count()))->toBe(1);

    $message = 'Limite do plano atingido: 1 de 1 contrato cadastrado (rascunhos incluídos). Exclua um contrato que não usa ou fale com o suporte do Equilibra.gov para mudar de plano.';
    $this->post('/documentos', ['files' => [UploadedFile::fake()->createWithContent('outro.pdf', PdfFactory::withText(['Contrato 2']))]])
        ->assertSessionHas('refused', ["outro.pdf: {$message}"]);
    // Several files at once: the empty draft is not even opened.
    $this->post('/documentos', ['files' => [
        UploadedFile::fake()->createWithContent('a.pdf', PdfFactory::withText(['A'])),
        UploadedFile::fake()->createWithContent('b.pdf', PdfFactory::withText(['B'])),
    ]])->assertRedirect('/documentos/enviar')->assertSessionHas('error', $message);
    expect(app(TenantContext::class)->runAs($this->company, fn () => Contract::query()->count()))->toBe(1);

    Sanctum::actingAs($this->manager);
    $this->postJson('/api/contract-documents', ['file' => UploadedFile::fake()->createWithContent('api.pdf', PdfFactory::withText(['Contrato 3']))])
        ->assertStatus(422)->assertJsonPath('message', $message);
    $supplier = app(TenantContext::class)->runAs($this->company, fn () => Supplier::factory()->create());
    $this->postJson('/api/contracts', [
        'supplier_id' => $supplier->id, 'number' => '012/2026', 'object' => 'Limpeza', 'category' => 'servico_dedicacao_exclusiva',
        'total_value' => '1500000.00', 'signed_on' => '2026-01-15', 'starts_on' => '2026-02-01', 'ends_on' => '2027-01-31',
    ])->assertStatus(422)->assertJsonPath('message', $message);

    $this->get('/minha-empresa')->assertSee('Contratos cadastrados');
});

it('registers a company client with the business plans only (ADM)', function () {
    Notification::fake();
    DB::table('municipalities')->insert(['ibge_code' => '3509502', 'name' => 'Campinas', 'state' => 'SP', 'search_name' => 'campinas']);
    signIn(User::factory()->superAdmin()->create());

    $payload = [
        'type' => 'empresa', 'legal_name' => 'Terceiriza Tudo Ltda.', 'cnpj' => '59.854.927/0001-31',
        'city' => 'Campinas', 'state' => 'SP', 'population' => '', 'max_users' => '', 'max_analyses_per_year' => '', 'max_contracts' => '',
        'subscription_starts_on' => '2026-12-01', 'subscription_ends_on' => '2027-11-30', 'subscription_status' => 'ativo',
        'manager_name' => 'Dono', 'manager_email' => 'dono@terceiriza.test',
    ];

    $this->post('/admin/clientes', [...$payload, 'plan' => 'camara'])
        ->assertSessionHasErrors(['plan' => 'Empresa usa os planos Gratuito, Pro, Terceirização ou Personalizado.']);

    $this->post('/admin/clientes', [...$payload, 'plan' => 'empresa_terceirizacao'])->assertRedirect();
    $tenant = Tenant::query()->where('cnpj', '59854927000131')->sole();
    expect($tenant->plan)->toBe(SubscriptionPlan::Outsourcing)
        ->and($tenant->max_users)->toBe(10)
        ->and($tenant->max_contracts)->toBe(150)
        ->and($tenant->max_analyses_per_year)->toBeNull();

    $this->get('/admin/clientes')->assertOk()->assertSee('Terceiriza Tudo Ltda.');
});

it('changes the menu and the guide by type of client', function () {
    signIn($this->manager);
    $this->get('/como-usar')->assertOk()
        ->assertSee('Como usar o Equilibra.gov na sua empresa')
        ->assertSee('Direito a pedir aumento')
        ->assertSee('Pleitos e prazos')
        ->assertSee('Minha empresa')
        ->assertDontSee('Meu órgão');

    $body = Tenant::factory()->create();
    signIn(User::factory()->manager()->for($body)->create());
    $this->get('/como-usar')->assertOk()
        ->assertSee('Como usar o Equilibra.gov')
        ->assertDontSee('na sua empresa')
        ->assertSee('Meu órgão')
        ->assertDontSee('Pleitos e prazos');
});
