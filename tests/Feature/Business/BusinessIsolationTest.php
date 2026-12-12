<?php

use App\Enums\ClaimKind;
use App\Models\ContractorClaim;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Claims\ClaimService;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Laravel\Sanctum\Sanctum;

/*
| A company and a public body never see each other's data — even when the
| company executes a contract for that very public body — and each one only
| reaches the screens of its own module (the other module answers 404).
*/

beforeEach(function () {
    $this->seed(TaxParameterSeeder::class);

    $this->company = Tenant::factory()->company()->create();
    $this->companyUser = User::factory()->manager()->for($this->company)->create();
    $this->body = Tenant::factory()->create();
    $this->bodyUser = User::factory()->manager()->for($this->body)->create();

    $this->companyContract = businessReductionContract($this->company);
    $this->bodyContract = webAnalyzedContract($this->body, 'ORG-01/2025');
    $this->claim = app(TenantContext::class)->runAs($this->company,
        fn () => app(ClaimService::class)->open($this->companyContract, ClaimKind::Defense, $this->companyUser));
});

it('keeps the web screens of each client to its own contracts', function () {
    signIn($this->companyUser);
    $this->get("/contratos/{$this->bodyContract->id}")->assertNotFound();
    $this->get("/contratos/{$this->bodyContract->id}/relatorio")->assertNotFound();
    $this->get("/contratos/{$this->bodyContract->id}/pleito/pedido")->assertNotFound();
    $this->get("/contratos/{$this->bodyContract->id}/pleito/manifestacao/documento")->assertNotFound();
    $this->put("/contratos/{$this->bodyContract->id}/dados-da-empresa", ['employee_count' => 3])->assertNotFound();
    $this->get('/contratos')->assertOk()->assertDontSee('ORG-01/2025');
    $this->get('/')->assertOk()->assertDontSee('ORG-01/2025');

    signIn($this->bodyUser);
    $this->get("/contratos/{$this->companyContract->id}")->assertNotFound();
    $this->get("/contratos/{$this->companyContract->id}/relatorio")->assertNotFound();
    $this->get('/contratos')->assertOk()->assertDontSee('EMP-RED/2024');
    $this->get('/')->assertOk()->assertDontSee('EMP-RED/2024');
});

it('keeps the API of each client to its own contracts and claims', function () {
    Sanctum::actingAs($this->companyUser);
    $this->getJson("/api/contracts/{$this->bodyContract->id}")->assertNotFound();
    $this->getJson("/api/contracts/{$this->bodyContract->id}/report")->assertNotFound();
    $this->getJson("/api/contracts/{$this->bodyContract->id}/claims/pedido")->assertNotFound();
    expect(collect($this->getJson('/api/contracts')->assertOk()->json('data'))->pluck('number')->all())->toBe(['EMP-RED/2024']);
    expect(collect($this->getJson('/api/reports/portfolio')->json('data.groups'))->flatMap(fn ($g) => $g['contracts'])->pluck('number')->all())->toBe(['EMP-RED/2024']);

    Sanctum::actingAs($this->bodyUser);
    $this->getJson("/api/contracts/{$this->companyContract->id}")->assertNotFound();
    $this->getJson("/api/contracts/{$this->companyContract->id}/claims/manifestacao")->assertNotFound();
    $this->patchJson("/api/contracts/{$this->companyContract->id}/claims/manifestacao", ['notes' => 'x'])->assertNotFound();
    expect(collect($this->getJson('/api/contracts')->json('data'))->pluck('number')->all())->toBe(['ORG-01/2025']);
});

it('answers 404 to the screens of the other module', function () {
    signIn($this->bodyUser);
    foreach (['/pleitos', '/minha-empresa', "/contratos/{$this->bodyContract->id}/pleito/pedido"] as $url) {
        $this->get($url)->assertNotFound();
    }
    $this->put("/contratos/{$this->bodyContract->id}/pleito/pedido", ['notes' => 'x'])->assertNotFound();
    $this->post('/minha-empresa/receita')->assertNotFound();
    $this->get('/meu-orgao')->assertOk();

    signIn($this->companyUser);
    $this->get('/meu-orgao')->assertNotFound();
    $this->get('/minha-empresa')->assertOk();
    $this->get('/pleitos')->assertOk();

    // A public body's own contract has no claims, through the API either.
    Sanctum::actingAs($this->bodyUser);
    $this->getJson("/api/contracts/{$this->bodyContract->id}/claims/pedido")->assertNotFound();
});

it('never lists another client\'s claims (tenant scope on contractor_claims)', function () {
    $other = Tenant::factory()->company()->create();
    $otherUser = User::factory()->manager()->for($other)->create();
    $otherContract = businessIncreaseContract($other, 'OUTRA-01/2024');
    app(TenantContext::class)->runAs($other, fn () => app(ClaimService::class)->open($otherContract, ClaimKind::Request, $otherUser));

    expect(app(TenantContext::class)->runAs($this->company, fn () => ContractorClaim::query()->pluck('id')->all()))->toBe([$this->claim->id]);

    signIn($this->companyUser);
    $this->get('/pleitos')->assertOk()->assertSee('EMP-RED/2024')->assertDontSee('OUTRA-01/2024');
    $this->get("/contratos/{$otherContract->id}/pleito/pedido")->assertNotFound();
});
