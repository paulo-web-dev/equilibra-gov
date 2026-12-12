<?php

use App\Domain\Extraction\ContractExtractor;
use App\Enums\SubscriptionStatus;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| Profiles applied by the policies on every screen and on the API:
| gestor and analista change, leitor only reads, the super admin has no
| client data, a suspended or expired subscription only reads, and a client
| never sees another's data.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TaxParameterSeeder::class);
    BrasilApiFake::answer(BrasilApiFake::company());
    app()->instance(ContractExtractor::class, FakeContractExtractor::with());

    $this->tenant = Tenant::factory()->create(['legal_name' => 'Prefeitura de Teste']);
    $this->manager = User::factory()->manager()->for($this->tenant)->create();
    $this->analyst = User::factory()->analyst()->for($this->tenant)->create();
    $this->reader = User::factory()->reader()->for($this->tenant)->create();
    $this->contract = webAnalyzedContract($this->tenant);
    $this->draft = platformDraft($this->tenant, $this->analyst);
});

describe('web', function () {
    it('lets the reader see everything and change nothing', function () {
        signIn($this->reader);

        $this->get('/')->assertOk()->assertDontSee('id="acao-enviar"', false);
        $this->get('/contratos')->assertOk()->assertSee('015/2024');
        $this->get("/contratos/{$this->contract->id}")->assertOk()->assertDontSee('Refazer análise</button>', false);
        $this->get("/contratos/{$this->contract->id}/relatorio")->assertOk();
        $this->get('/documentos')->assertOk();
        $this->get("/contratos/{$this->draft->id}/conferencia")->assertOk()
            ->assertSee('Seu perfil (Leitor) só consulta')
            ->assertDontSee('Marcar como conferido e analisar')
            ->assertDontSee('Salvar correção');

        $denied = 'Seu perfil (Leitor) só consulta.';
        $this->get('/documentos/enviar')->assertForbidden()->assertSee($denied);
        $this->post('/documentos', ['files' => [FakeContractExtractor::upload('leitor')]])->assertForbidden();
        $this->post("/contratos/{$this->contract->id}/analises")->assertForbidden();
        $this->post("/contratos/{$this->draft->id}/campos/number", ['action' => 'confirm'])->assertForbidden();
        $this->post("/contratos/{$this->draft->id}/campos-alta-confianca")->assertForbidden();
        $this->post("/contratos/{$this->draft->id}/enriquecer")->assertForbidden();
        $this->post("/contratos/{$this->draft->id}/conferir")->assertForbidden();
        $this->post("/documentos/{$this->draft->documents()->first()->id}/extrair")->assertForbidden();

        // User administration is the manager's.
        $this->get('/usuarios')->assertForbidden();
        $this->get('/meu-orgao')->assertForbidden();

        expect($this->contract->analyses()->distinct()->count('run_uuid'))->toBe(1);
    });

    it('lets the analyst send, review and analyze, but not manage users', function () {
        signIn($this->analyst);

        $this->get('/')->assertOk()->assertSee('id="acao-enviar"', false)->assertDontSee('Gestão do órgão');
        $this->get('/documentos/enviar')->assertOk();
        $this->post("/contratos/{$this->contract->id}/analises")->assertRedirect("/contratos/{$this->contract->id}#veredito");
        $this->post("/contratos/{$this->draft->id}/campos/number", ['action' => 'confirm'])->assertRedirect();

        $this->get('/usuarios')->assertForbidden()->assertSee('Acesso restrito ao gestor do órgão.');
        $this->get('/meu-orgao')->assertForbidden();
        $this->post('/usuarios', ['name' => 'X', 'email' => 'x@teste.test', 'role' => 'leitor'])->assertForbidden();
    });

    it('gives the manager everything, users and "Meu órgão" included', function () {
        signIn($this->manager);

        $this->get('/')->assertOk()->assertSee('Gestão do órgão')->assertSee(route('users.index'), false)->assertSee(route('organization.show'), false);
        $this->get('/usuarios')->assertOk()->assertSee($this->reader->email);
        $this->get('/meu-orgao')->assertOk()->assertSee('Prefeitura de Teste');
        $this->post("/contratos/{$this->contract->id}/analises")->assertRedirect();
    });

    it('keeps the super admin out of client data and in the ADM module', function () {
        $admin = User::factory()->superAdmin()->create();
        signIn($admin);

        $this->get('/')->assertRedirect(route('admin.dashboard'));
        $this->get('/contratos')->assertRedirect(route('admin.dashboard'));
        $this->get("/contratos/{$this->contract->id}")->assertRedirect(route('admin.dashboard'));
        $this->post("/contratos/{$this->contract->id}/analises")->assertForbidden();
        $this->get('/admin')->assertOk()->assertSee('Painel da plataforma')->assertDontSee('015/2024');
    });

    it('closes the ADM module to every client profile', function () {
        foreach ([$this->manager, $this->analyst, $this->reader] as $user) {
            signIn($user);
            $this->get('/admin')->assertForbidden();
            $this->get('/admin/clientes')->assertForbidden();
            $this->post('/admin/clientes', [])->assertForbidden();
            $this->post("/admin/clientes/{$this->tenant->id}/entrar-como")->assertForbidden();
        }
    });

    it('turns a suspended or expired subscription into read only, with the notice', function (array $subscription, string $notice) {
        $this->tenant->forceFill($subscription)->save();
        signIn($this->manager);

        $this->get('/')->assertOk()->assertSee($notice)->assertDontSee('id="acao-enviar"', false);
        $this->get("/contratos/{$this->contract->id}")->assertOk();
        $this->get('/documentos/enviar')->assertForbidden()->assertSee($notice);
        $this->post("/contratos/{$this->contract->id}/analises")->assertForbidden();
        $this->post("/contratos/{$this->draft->id}/conferir")->assertForbidden();
        $this->post('/usuarios', ['name' => 'Novo', 'email' => 'novo@teste.test', 'role' => 'analista'])->assertForbidden();
        $this->get('/usuarios')->assertOk()->assertSee($notice);
        $this->get('/meu-orgao')->assertOk()->assertSee($this->tenant->subscriptionStatus()->label());
    })->with([
        'suspended' => [['subscription_status' => SubscriptionStatus::Suspended], 'Assinatura suspensa'],
        'expired by date' => [['subscription_status' => SubscriptionStatus::Active, 'subscription_ends_on' => '2026-01-31'], 'Assinatura vencida em 31/01/2026'],
    ]);

    it('never shows another client\'s contracts, documents or users (404)', function () {
        $other = Tenant::factory()->create();
        $otherContract = webAnalyzedContract($other, '777/2026');
        $otherUser = User::factory()->manager()->for($other)->create();
        $otherDraft = platformDraft($other, $otherUser, 'alheio');
        signIn($this->manager);

        $this->get("/contratos/{$otherContract->id}")->assertNotFound();
        $this->get("/contratos/{$otherContract->id}/relatorio")->assertNotFound();
        $this->post("/contratos/{$otherContract->id}/analises")->assertNotFound();
        $this->get("/contratos/{$otherDraft->id}/conferencia")->assertNotFound();
        $otherDocument = app(TenantContext::class)->runAs($other, fn () => $otherDraft->documents()->first());
        $this->get("/documentos/{$otherDocument->id}/arquivo")->assertNotFound();
        $this->post("/documentos/{$otherDocument->id}/extrair")->assertNotFound();
        $this->post("/usuarios/{$otherUser->id}/desativar")->assertNotFound();
        $this->put("/usuarios/{$otherUser->id}/perfil", ['role' => 'leitor'])->assertNotFound();
        $this->get('/usuarios')->assertOk()->assertDontSee($otherUser->email);
        $this->get('/contratos')->assertOk()->assertDontSee('777/2026');

        expect($otherUser->refresh()->isDeactivated())->toBeFalse();
    });
});

describe('API', function () {
    function apiContractPayload(int $supplierId): array
    {
        return [
            'supplier_id' => $supplierId, 'number' => 'API-1/2026', 'object' => 'Serviço de teste', 'category' => 'servico',
            'total_value' => '120000.00', 'starts_on' => '2026-03-01', 'ends_on' => '2027-02-28',
        ];
    }

    it('lets the reader read and refuses every change with the reason in Portuguese', function () {
        Sanctum::actingAs($this->reader);
        $supplier = app(TenantContext::class)->runAs($this->tenant, fn () => Supplier::factory()->create());

        $this->getJson('/api/contracts')->assertOk();
        $this->getJson("/api/contracts/{$this->contract->id}/report")->assertOk();
        $this->getJson('/api/suppliers')->assertOk();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.role', 'leitor')->assertJsonPath('data.tenant.read_only', false);

        $message = 'Seu perfil (Leitor) só consulta. Peça ao gestor do órgão um perfil de analista para enviar, conferir ou analisar.';
        $this->postJson('/api/contracts', apiContractPayload($supplier->id))->assertForbidden()->assertJsonPath('message', $message);
        $this->patchJson("/api/contracts/{$this->contract->id}", ['object' => 'Outro'])->assertForbidden();
        $this->deleteJson("/api/contracts/{$this->contract->id}")->assertForbidden();
        $this->postJson('/api/suppliers', ['cnpj' => '11222333000181', 'legal_name' => 'X'])->assertForbidden();
        $this->patchJson("/api/suppliers/{$supplier->id}", ['legal_name' => 'Y'])->assertForbidden();
        $this->deleteJson("/api/suppliers/{$supplier->id}")->assertForbidden();
        $this->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload('api')])->assertForbidden();
        $this->postJson("/api/contracts/{$this->contract->id}/analyses")->assertForbidden();
        $this->postJson("/api/contracts/{$this->draft->id}/review")->assertForbidden();
        $this->postJson("/api/contracts/{$this->draft->id}/enrich")->assertForbidden();
        $this->patchJson("/api/contracts/{$this->draft->id}/fields/number", ['value' => 'X'])->assertForbidden();
    });

    it('lets the analyst and the manager change', function (string $who) {
        Sanctum::actingAs($this->{$who});
        $supplier = app(TenantContext::class)->runAs($this->tenant, fn () => Supplier::factory()->create());

        $this->postJson('/api/contracts', apiContractPayload($supplier->id))->assertCreated();
        $this->postJson("/api/contracts/{$this->contract->id}/analyses")->assertCreated();
    })->with(['analyst', 'manager']);

    it('refuses changes when the subscription is suspended', function () {
        $this->tenant->forceFill(['subscription_status' => SubscriptionStatus::Suspended])->save();
        Sanctum::actingAs($this->analyst);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.tenant.read_only', true)->assertJsonPath('data.tenant.subscription_status', 'suspenso');
        $this->getJson('/api/contracts')->assertOk();
        $this->postJson("/api/contracts/{$this->contract->id}/analyses")->assertForbidden()
            ->assertJsonPath('message', 'Assinatura suspensa: o acesso está somente para leitura. Fale com o suporte do Equilibra.gov.');
    });

    it('keeps the super admin and deactivated users out of client data', function () {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $this->getJson('/api/contracts')->assertForbidden();

        $this->analyst->forceFill(['deactivated_at' => now()])->save();
        Sanctum::actingAs($this->analyst->refresh());
        $this->getJson('/api/contracts')->assertUnauthorized();
    });

    it('never answers another client\'s records (404)', function () {
        $other = webAnalyzedContract(Tenant::factory()->create(), '888/2026');
        Sanctum::actingAs($this->manager);

        $this->getJson("/api/contracts/{$other->id}")->assertNotFound();
        $this->postJson("/api/contracts/{$other->id}/analyses")->assertNotFound();
        $this->getJson('/api/contracts')->assertOk()->assertJsonMissing(['number' => '888/2026']);
    });
});
