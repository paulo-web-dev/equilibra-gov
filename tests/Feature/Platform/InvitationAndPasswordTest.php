<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use App\Notifications\UserInvitation;
use App\Services\Platform\TenantUsers;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

/* Invitation link (first password) and "esqueci a senha". */

beforeEach(function () {
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['legal_name' => 'Prefeitura de Teste']);
    $this->manager = User::factory()->manager()->for($this->tenant)->create();
});

function inviteLink(User $user): string
{
    $url = null;
    Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $n) use ($user, &$url) {
        $url = $n->url($user);

        return true;
    });

    return $url;
}

it('accepts the invitation: sets the password, signs in and audits', function () {
    $invited = app(TenantUsers::class)->invite($this->tenant, 'Rita', 'rita@teste.test', UserRole::Analyst, $this->manager);
    $url = inviteLink($invited);
    preg_match('#/convite/([^?]+)#', $url, $m);

    $this->get($url)->assertOk()->assertSee('Bem-vindo(a), Rita')->assertSee('Prefeitura de Teste')->assertSee('Analista');
    $this->post('/convite', ['token' => $m[1], 'email' => 'rita@teste.test', 'password' => 'curta', 'password_confirmation' => 'curta'])
        ->assertSessionHasErrors('password');
    $this->post('/convite', ['token' => $m[1], 'email' => 'rita@teste.test', 'password' => 'senha-nova-1', 'password_confirmation' => 'senha-nova-1'])
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($invited);
    expect($invited->refresh()->isActive())->toBeTrue()->and($invited->invitation_accepted_at)->not->toBeNull();
    expect(app(TenantContext::class)->runAs($this->tenant, fn () => AuditLog::query()->orderBy('id')->pluck('action')->map->value->all()))
        ->toBe(['convite_enviado', 'convite_aceito']);

    // The link works once.
    auth()->logout();
    $this->get($url)->assertOk()->assertSee('Convite inválido');
});

it('refuses a wrong, expired or replaced invitation link', function () {
    $invited = app(TenantUsers::class)->invite($this->tenant, 'Rita', 'rita@teste.test', UserRole::Analyst, $this->manager);
    preg_match('#/convite/([^?]+)#', inviteLink($invited), $m);

    $this->get('/convite/errado?email=rita@teste.test')->assertOk()->assertSee('Convite inválido');
    $this->post('/convite', ['token' => 'errado', 'email' => 'rita@teste.test', 'password' => 'senha-nova-1', 'password_confirmation' => 'senha-nova-1'])
        ->assertSessionHasErrors(['email' => 'Convite inválido, vencido ou já usado. Peça ao gestor que reenvie o convite.']);

    $this->travel(8)->days();
    $this->get("/convite/{$m[1]}?email=rita@teste.test")->assertSee('Convite inválido');
    $this->assertGuest();
    expect($invited->refresh()->isPendingInvitation())->toBeTrue();
});

it('sends the reset link to active users only, with the same answer for any e-mail', function () {
    $user = User::factory()->analyst()->for($this->tenant)->create(['email' => 'ativo@teste.test']);
    $off = User::factory()->analyst()->for($this->tenant)->deactivated()->create(['email' => 'off@teste.test']);
    $pending = app(TenantUsers::class)->invite($this->tenant, 'Pendente', 'pendente@teste.test', UserRole::Reader, $this->manager);

    $this->get('/entrar')->assertSee('Esqueci a senha');
    $this->get('/esqueci-a-senha')->assertOk();
    foreach (['ativo@teste.test', 'off@teste.test', 'ninguem@teste.test', 'pendente@teste.test'] as $email) {
        $this->post('/esqueci-a-senha', ['email' => $email])->assertSessionHas('status', 'Se o e-mail estiver cadastrado e ativo, você vai receber um link para definir a senha em instantes.');
    }

    Notification::assertSentTo($user, PasswordResetLink::class);
    Notification::assertNotSentTo($off, PasswordResetLink::class);
    // A pending invitation gets the invitation again (the link that sets the first password).
    Notification::assertSentToTimes($pending, UserInvitation::class, 2);
});

it('resets the password through the link and audits it', function () {
    $user = User::factory()->analyst()->for($this->tenant)->create(['email' => 'ativo@teste.test']);
    $this->post('/esqueci-a-senha', ['email' => 'ativo@teste.test']);

    $token = null;
    Notification::assertSentTo($user, PasswordResetLink::class, function (PasswordResetLink $n) use (&$token, $user) {
        $token = $n->token;

        return $n->toMail($user)->subject === 'Redefinição de senha · Equilibra.gov';
    });

    $this->get("/redefinir-senha/{$token}?email=ativo@teste.test")->assertOk()->assertSee('Redefinir senha');
    $this->post('/redefinir-senha', ['token' => 'errado', 'email' => 'ativo@teste.test', 'password' => 'outra-senha-9', 'password_confirmation' => 'outra-senha-9'])
        ->assertSessionHasErrors(['email' => 'Link inválido ou vencido. Peça um novo em "Esqueci a senha".']);
    $this->post('/redefinir-senha', ['token' => $token, 'email' => 'ativo@teste.test', 'password' => 'outra-senha-9', 'password_confirmation' => 'outra-senha-9'])
        ->assertRedirect('/entrar')->assertSessionHas('status', 'Senha redefinida. Entre com a nova senha.');

    $this->post('/entrar', ['email' => 'ativo@teste.test', 'password' => 'outra-senha-9'])->assertRedirect('/');
    expect(app(TenantContext::class)->runAs($this->tenant, fn () => AuditLog::query()->where('action', 'senha_redefinida')->count()))->toBe(1);
});

it('keeps a pending invitation from signing in', function () {
    $invited = app(TenantUsers::class)->invite($this->tenant, 'Rita', 'rita@teste.test', UserRole::Analyst, $this->manager);
    $invited->forceFill(['password' => 'qualquer-coisa'])->save();

    $this->post('/entrar', ['email' => 'rita@teste.test', 'password' => 'qualquer-coisa'])->assertSessionHasErrors('email');
    $this->assertGuest();
});
