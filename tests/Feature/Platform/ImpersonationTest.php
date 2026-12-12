<?php

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantScope;
use Database\Seeders\TaxParameterSeeder;

/*
| "Entrar como": the super admin sees the system as a client user does,
| with the banner, every change blocked, and start/end in the client's audit.
*/

beforeEach(function () {
    $this->seed(TaxParameterSeeder::class);
    $this->tenant = Tenant::factory()->create(['legal_name' => 'Prefeitura de Teste']);
    $this->manager = User::factory()->manager()->for($this->tenant)->create(['name' => 'Gina Gestora']);
    $this->contract = webAnalyzedContract($this->tenant);
    $this->admin = User::factory()->superAdmin()->create(['name' => 'Sara Super']);
});

function tenantAudit(Tenant $tenant)
{
    return AuditLog::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->orderBy('id')->get();
}

it('enters as the client manager with a visible banner, read only, and comes back', function () {
    signIn($this->admin);

    $this->post("/admin/clientes/{$this->tenant->id}/entrar-como")->assertRedirect('/');
    $this->assertAuthenticatedAs($this->manager);

    $this->get('/')->assertOk()
        ->assertSee('Você está vendo como Gina Gestora')
        ->assertSee('Prefeitura de Teste')
        ->assertSee('Voltar ao ADM')
        ->assertDontSee('id="acao-enviar"', false);
    $this->get("/contratos/{$this->contract->id}")->assertOk()->assertSee('015/2024')->assertDontSee('Refazer análise</button>', false);
    $this->get('/usuarios')->assertOk()->assertSee('Modo "entrar como"');

    // Changes are blocked: they would be signed by the client user.
    $this->post("/contratos/{$this->contract->id}/analises")->assertForbidden()->assertSee('Modo "entrar como"');
    $this->post('/usuarios', ['name' => 'X', 'email' => 'x@teste.test', 'role' => 'leitor'])->assertForbidden();
    $this->get('/documentos/enviar')->assertForbidden();
    // The ADM module is the super admin's, not the impersonated user's.
    $this->get('/admin')->assertForbidden();
    expect($this->contract->analyses()->distinct()->count('run_uuid'))->toBe(1);

    $this->post('/entrar-como/encerrar')->assertRedirect("/admin/clientes/{$this->tenant->id}")->assertSessionHas('status', 'Você saiu do modo "entrar como".');
    $this->assertAuthenticatedAs($this->admin);
    $this->get('/admin')->assertOk();

    $logs = tenantAudit($this->tenant);
    expect($logs->pluck('action')->map->value->all())->toBe(['ver_como_iniciado', 'ver_como_encerrado'])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$this->admin->id])
        ->and($logs->first()->subject_id)->toBe($this->manager->id)
        ->and($logs->first()->description)->toBe('Sara Super (super administrador) entrou como Gina Gestora (Gestor).');

    // The client's manager sees the platform access in "Meu órgão".
    signIn($this->manager);
    $this->get('/meu-orgao')->assertOk()->assertSee('"Entrar como" iniciado')->assertSee('Sara Super');
});

it('enters as a chosen active user, never as a pending, deactivated or other client\'s user', function () {
    $reader = User::factory()->reader()->for($this->tenant)->create(['name' => 'Léo Leitor']);
    $pending = User::factory()->analyst()->for($this->tenant)->invited()->create();
    $off = User::factory()->analyst()->for($this->tenant)->deactivated()->create();
    $stranger = User::factory()->manager()->for(Tenant::factory())->create();
    signIn($this->admin);

    $this->post("/admin/clientes/{$this->tenant->id}/entrar-como", ['user_id' => $pending->id])->assertSessionHas('error');
    $this->post("/admin/clientes/{$this->tenant->id}/entrar-como", ['user_id' => $off->id])->assertSessionHas('error');
    $this->post("/admin/clientes/{$this->tenant->id}/entrar-como", ['user_id' => $stranger->id])->assertSessionHas('error');
    $this->assertAuthenticatedAs($this->admin);

    $this->post("/admin/clientes/{$this->tenant->id}/entrar-como", ['user_id' => $reader->id])->assertRedirect('/');
    $this->assertAuthenticatedAs($reader);
    $this->get('/')->assertSee('Você está vendo como Léo Leitor');
});

it('says when the client has no active user to enter as', function () {
    $empty = Tenant::factory()->create();
    User::factory()->manager()->for($empty)->invited()->create();
    signIn($this->admin);

    $this->post("/admin/clientes/{$empty->id}/entrar-como")
        ->assertSessionHas('error', 'O cliente não tem um usuário ativo para entrar como (o convite do gestor pode estar pendente).');
    expect(tenantAudit($empty))->toHaveCount(0);
});

it('does nothing for a client user who asks to leave impersonation', function () {
    signIn($this->manager);

    $this->post('/entrar-como/encerrar')->assertRedirect('/');
    $this->assertAuthenticatedAs($this->manager);
});
