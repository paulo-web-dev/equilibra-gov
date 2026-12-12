<?php

use App\Enums\UserRole;
use App\Exceptions\BusinessRuleViolation;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Services\Platform\TenantUsers;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

/*
| "Usuários": the client's manager invites (blocked at the plan limit),
| changes profiles, deactivates and reactivates; every change is audited.
*/

beforeEach(function () {
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['legal_name' => 'Câmara de Teste']);
    $this->tenant->forceFill(['max_users' => 3])->save();
    $this->manager = User::factory()->manager()->for($this->tenant)->create(['name' => 'Gina Gestora']);
    $this->analyst = User::factory()->analyst()->for($this->tenant)->create(['name' => 'Ana Analista', 'password' => 'segredo-123']);
});

function auditActions(Tenant $tenant): array
{
    return app(TenantContext::class)->runAs($tenant, fn () => AuditLog::query()->orderBy('id')->pluck('action')->map->value->all());
}

it('invites by e-mail with the chosen profile and audits it', function () {
    signIn($this->manager);

    $this->get('/usuarios')->assertOk()->assertSee('2 de 3 usuário(s) no plano')->assertSee('Ana Analista');
    $this->post('/usuarios', ['name' => 'Léo Leitor', 'email' => 'LEO@Teste.test', 'role' => 'leitor'])
        ->assertSessionHas('status', 'Convite enviado para leo@teste.test. O link para definir a senha vale por 7 dias.');

    $invited = User::query()->where('email', 'leo@teste.test')->sole();
    expect($invited->tenant_id)->toBe($this->tenant->id)
        ->and($invited->role)->toBe(UserRole::Reader)
        ->and($invited->isPendingInvitation())->toBeTrue()
        ->and($invited->invited_by)->toBe($this->manager->id);

    Notification::assertSentTo($invited, UserInvitation::class, function (UserInvitation $n) use ($invited) {
        $mail = $n->toMail($invited);

        return $n->organization === 'Câmara de Teste'
            && $mail->subject === 'Convite para o Equilibra.gov · Câmara de Teste'
            && str_contains($mail->actionUrl, '/convite/') && str_contains($mail->actionUrl, 'email=leo%40teste.test');
    });

    expect(auditActions($this->tenant))->toBe(['convite_enviado']);
    $this->get('/usuarios')->assertSee('Convite pendente')->assertSee('Reenviar convite')->assertSee('Convite enviado a Léo Leitor');
});

it('blocks the invitation at the plan limit, with a clear message', function () {
    User::factory()->reader()->for($this->tenant)->invited()->create(); // pending invitations count
    signIn($this->manager);

    $message = 'Limite do plano atingido: 3 de 3 usuários (ativos e convites pendentes). Desative um usuário ou fale com o suporte do Equilibra.gov para ampliar o plano.';
    $this->get('/usuarios')->assertOk()->assertSee($message);
    $this->post('/usuarios', ['name' => 'Mais Um', 'email' => 'mais@teste.test', 'role' => 'analista'])->assertSessionHas('error', $message);

    expect(User::query()->where('email', 'mais@teste.test')->exists())->toBeFalse();
    Notification::assertNothingSent();

    // Deactivating frees the seat; reactivating needs it back.
    $this->post("/usuarios/{$this->analyst->id}/desativar")->assertSessionHas('status');
    $this->post('/usuarios', ['name' => 'Mais Um', 'email' => 'mais@teste.test', 'role' => 'analista'])->assertSessionHas('status');
    $this->post("/usuarios/{$this->analyst->id}/reativar")->assertSessionHas('error', $message);
    expect($this->analyst->refresh()->isDeactivated())->toBeTrue();
});

it('refuses an e-mail that already has access, here or in another client', function () {
    $elsewhere = User::factory()->for(Tenant::factory())->create(['email' => 'ja@outro.test']);
    signIn($this->manager);

    $this->post('/usuarios', ['name' => 'Repetido', 'email' => $this->analyst->email, 'role' => 'leitor'])
        ->assertSessionHas('error', 'Este e-mail já tem acesso ao Equilibra.gov. Use outro e-mail.');
    $this->post('/usuarios', ['name' => 'Repetido', 'email' => 'ja@outro.test', 'role' => 'leitor'])->assertSessionHas('error');
    $this->post('/usuarios', ['name' => 'Plataforma', 'email' => 'p@teste.test', 'role' => 'super_admin'])->assertSessionHasErrors('role');

    expect($elsewhere->refresh()->tenant_id)->not->toBe($this->tenant->id);
});

it('changes profiles, deactivates and reactivates, with the audit trail', function () {
    signIn($this->manager);

    $this->put("/usuarios/{$this->analyst->id}/perfil", ['role' => 'leitor'])->assertSessionHas('status', 'Perfil de Ana Analista alterado.');
    expect($this->analyst->refresh()->role)->toBe(UserRole::Reader);

    $this->post("/usuarios/{$this->analyst->id}/desativar")->assertSessionHas('status', 'Ana Analista desativado. O acesso foi encerrado.');
    expect($this->analyst->refresh()->isDeactivated())->toBeTrue();

    $this->post("/usuarios/{$this->analyst->id}/reativar")->assertSessionHas('status', 'Ana Analista reativado.');
    expect($this->analyst->refresh()->isActive())->toBeTrue();

    expect(auditActions($this->tenant))->toBe(['perfil_alterado', 'usuario_desativado', 'usuario_reativado']);
    $log = app(TenantContext::class)->runAs($this->tenant, fn () => AuditLog::query()->where('action', 'perfil_alterado')->sole());
    expect($log->user_id)->toBe($this->manager->id)
        ->and($log->subject_id)->toBe($this->analyst->id)
        ->and($log->changes)->toBe(['role' => ['from' => 'analista', 'to' => 'leitor']])
        ->and($log->ip_address)->toBe('127.0.0.1');
});

it('never leaves the client without an active manager, and nobody changes themselves', function () {
    signIn($this->manager);

    $this->put("/usuarios/{$this->manager->id}/perfil", ['role' => 'leitor'])->assertSessionHas('error', 'Você não pode alterar o próprio perfil. Peça a outro gestor do órgão.');
    $this->post("/usuarios/{$this->manager->id}/desativar")->assertSessionHas('error', 'Você não pode desativar a si mesmo. Peça a outro gestor do órgão.');

    // A second manager can be demoted only while another active one remains.
    $this->put("/usuarios/{$this->analyst->id}/perfil", ['role' => 'gestor'])->assertSessionHas('status');
    signIn($this->analyst->refresh());
    $this->put("/usuarios/{$this->manager->id}/perfil", ['role' => 'analista'])->assertSessionHas('status');
    signIn($this->manager->refresh());
    $this->get('/usuarios')->assertForbidden();

    signIn($this->analyst);
    $other = User::factory()->manager()->for($this->tenant)->invited()->create();
    $this->post("/usuarios/{$other->id}/desativar")->assertSessionHas('status'); // pending manager: not the last active one
    expect(User::query()->where('tenant_id', $this->tenant->id)->where('role', 'gestor')->active()->count())->toBe(1);

    // The last active manager stays.
    $this->post("/usuarios/{$this->manager->id}/reativar"); // not deactivated: nothing to do
    signIn($this->analyst);
    expect(fn () => app(TenantUsers::class)->deactivate($this->analyst, $this->manager))
        ->toThrow(BusinessRuleViolation::class, 'O órgão precisa de pelo menos um gestor ativo.');
});

it('resends a pending invitation with a new link', function () {
    signIn($this->manager);
    $this->post('/usuarios', ['name' => 'Pedro', 'email' => 'pedro@teste.test', 'role' => 'analista']);
    $pedro = User::query()->where('email', 'pedro@teste.test')->sole();

    $this->post("/usuarios/{$pedro->id}/reenviar-convite")->assertSessionHas('status', 'Convite reenviado para pedro@teste.test.');
    Notification::assertSentToTimes($pedro, UserInvitation::class, 2);

    $this->post("/usuarios/{$this->analyst->id}/reenviar-convite")->assertSessionHas('error', 'Ana Analista já aceitou o convite.');
    expect(auditActions($this->tenant))->toBe(['convite_enviado', 'convite_reenviado']);
});

it('cuts a deactivated user off: no login, the open session ends, API tokens are revoked', function () {
    $token = $this->analyst->createToken('celular')->plainTextToken;
    signIn($this->manager);
    $this->post("/usuarios/{$this->analyst->id}/desativar");
    auth()->logout();

    expect($this->analyst->tokens()->count())->toBe(0);
    $this->withToken($token)->getJson('/api/contracts')->assertUnauthorized();
    $this->postJson('/api/auth/tokens', ['email' => $this->analyst->email, 'password' => 'segredo-123', 'device_name' => 'x'])->assertUnprocessable();

    $this->post('/entrar', ['email' => $this->analyst->email, 'password' => 'segredo-123'])->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
    $this->assertGuest();

    // A session opened before the deactivation ends at the next request.
    $this->actingAs($this->analyst->refresh(), 'web');
    $this->get('/contratos')->assertRedirect('/entrar')->assertSessionHasErrors(['email' => 'Seu acesso foi desativado. Fale com o gestor do seu órgão.']);
    $this->assertGuest();
});
