<?php

use App\Enums\GovernmentSphere;
use App\Enums\PublicBodySubtype;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BrasilApiFake;

/*
| ADM module (super admin): clients with registration, plan, limits and
| subscription, the first manager invited by e-mail, the client list with
| use and the platform dashboard. Audited in each client's trail.
*/

beforeEach(function () {
    Notification::fake();
    DB::table('municipalities')->insert([
        ['ibge_code' => '3531001', 'name' => 'Monções', 'state' => 'SP', 'search_name' => 'moncoes'],
        ['ibge_code' => '3509502', 'name' => 'Campinas', 'state' => 'SP', 'search_name' => 'campinas'],
    ]);
    $this->admin = User::factory()->superAdmin()->create(['name' => 'Sara Super']);
    signIn($this->admin);
});

function clientPayload(array $overrides = []): array
{
    return [
        'type' => 'orgao_publico', 'sphere' => 'municipal', 'subtype' => 'camara',
        'legal_name' => 'Câmara Municipal de Monções', 'cnpj' => '51.345.890/0001-04',
        'city' => 'moncoes', 'state' => 'SP', 'population' => '',
        'plan' => '', 'max_users' => '', 'max_analyses_per_year' => '',
        'subscription_starts_on' => '2026-12-01', 'subscription_ends_on' => '2027-11-30', 'subscription_status' => 'em_teste',
        'manager_name' => 'Marta Gestora', 'manager_email' => 'marta@camara.test',
        ...$overrides,
    ];
}

it('registers a client with the plan suggested, the IBGE code and the manager invited, and audits it', function () {
    $this->get('/admin/clientes/novo')->assertOk()->assertSee('Gestor do cliente');

    $this->post('/admin/clientes', clientPayload())->assertRedirect()->assertSessionHas('status', 'Cliente cadastrado. Convite enviado ao gestor (marta@camara.test).');

    $tenant = Tenant::query()->where('cnpj', '51345890000104')->sole();
    expect($tenant->type)->toBe(TenantType::PublicBody)
        ->and($tenant->subtype)->toBe(PublicBodySubtype::CityCouncil)
        ->and($tenant->sphere)->toBe(GovernmentSphere::Municipal)
        ->and($tenant->city)->toBe('Monções')
        ->and($tenant->ibge_city_code)->toBe('3531001')
        ->and($tenant->plan)->toBe(SubscriptionPlan::CityCouncil)                  // suggested: council
        ->and($tenant->max_users)->toBe(config('equilibra.plans.camara.max_users')) // plan defaults
        ->and($tenant->max_analyses_per_year)->toBe(config('equilibra.plans.camara.max_analyses_per_year'))
        ->and($tenant->subscriptionStatus())->toBe(SubscriptionStatus::Trial);

    $manager = $tenant->users()->sole();
    expect($manager->role)->toBe(UserRole::Manager)->and($manager->isPendingInvitation())->toBeTrue()->and($manager->invited_by)->toBe($this->admin->id);
    Notification::assertSentTo($manager, UserInvitation::class, fn (UserInvitation $n) => $n->invitedBy === 'Sara Super');

    $logs = AuditLog::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->orderBy('id')->get();
    expect($logs->pluck('action')->map->value->all())->toBe(['cliente_cadastrado', 'convite_enviado'])
        ->and($logs->first()->user_id)->toBe($this->admin->id)
        ->and($logs->first()->changes['plan'])->toBe(['from' => null, 'to' => 'camara']);

    $this->get("/admin/clientes/{$tenant->id}")->assertOk()->assertSee('marta@camara.test')->assertSee('Convite pendente')->assertSee('Cliente cadastrado');
});

it('suggests the plan of a city hall by its population', function (?string $population, SubscriptionPlan $plan) {
    $this->post('/admin/clientes', clientPayload(['subtype' => 'prefeitura', 'legal_name' => 'Prefeitura', 'cnpj' => '59.854.927/0001-31', 'population' => $population ?? '']));

    expect(Tenant::query()->where('cnpj', '59854927000131')->sole()->plan)->toBe($plan);
})->with([
    'small' => ['2.300', SubscriptionPlan::UpTo10k],
    'medium' => ['35000', SubscriptionPlan::From10kTo50k],
    'large' => ['120000', SubscriptionPlan::Above50k],
    'unknown' => [null, SubscriptionPlan::Custom],
]);

it('validates the client form in Portuguese', function () {
    Tenant::factory()->create(['cnpj' => '51345890000104']);

    $this->post('/admin/clientes', clientPayload(['cnpj' => '51.345.890/0001-04']))->assertSessionHasErrors(['cnpj' => 'O valor informado em CNPJ já está em uso.']);
    $this->post('/admin/clientes', clientPayload(['cnpj' => '11.111.111/1111-11']))->assertSessionHasErrors('cnpj');
    $this->post('/admin/clientes', clientPayload(['cnpj' => '59.854.927/0001-31', 'city' => 'Cidade Inexistente']))->assertSessionHasErrors(['city' => 'Município não encontrado na lista do IBGE para a UF informada.']);
    $this->post('/admin/clientes', clientPayload(['cnpj' => '59.854.927/0001-31', 'subtype' => '']))->assertSessionHasErrors(['subtype' => 'O campo tipo do órgão é obrigatório.']);
    $this->post('/admin/clientes', clientPayload(['cnpj' => '59.854.927/0001-31', 'subscription_ends_on' => '2026-01-01']))->assertSessionHasErrors('subscription_ends_on');
    $this->post('/admin/clientes', clientPayload(['cnpj' => '59.854.927/0001-31', 'manager_email' => '']))->assertSessionHasErrors(['manager_email' => 'O campo e-mail do gestor é obrigatório.']);
    $this->post('/admin/clientes', clientPayload(['cnpj' => '59.854.927/0001-31', 'max_users' => 'muitos']))->assertSessionHasErrors('max_users');

    expect(Tenant::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

it('registers a private company (Empresário module) without public-body fields', function () {
    $this->post('/admin/clientes', clientPayload(['type' => 'empresa', 'sphere' => null, 'subtype' => null, 'legal_name' => 'Limpa Bem Serviços Ltda.', 'cnpj' => '11.222.333/0001-81', 'city' => 'Campinas', 'manager_email' => 'dono@limpabem.test']))
        ->assertRedirect();

    $company = Tenant::query()->where('cnpj', '11222333000181')->sole();
    expect($company->type)->toBe(TenantType::Company)->and($company->subtype)->toBeNull()->and($company->plan)->toBe(SubscriptionPlan::CompanyFree);

    $this->post('/admin/clientes', clientPayload(['type' => 'empresa', 'cnpj' => '59.854.927/0001-31']))->assertSessionHasErrors(['subtype', 'sphere']);
});

it('fills the form from the Receita Federal by the CNPJ', function () {
    BrasilApiFake::answer(BrasilApiFake::company(['cnpj' => '51345890000104', 'razao_social' => 'CAMARA MUNICIPAL DE MONCOES', 'municipio' => 'MONCOES', 'codigo_municipio_ibge' => 3531001]));

    $this->get('/admin/clientes/novo?cnpj=51.345.890/0001-04')->assertOk()
        ->assertSee('Dados preenchidos pela Receita Federal via BrasilAPI')
        ->assertSee('value="CAMARA MUNICIPAL DE MONCOES"', false)
        ->assertSee('value="Monções"', false)
        ->assertSee('<option value="camara" selected', false);

    BrasilApiFake::answer(404);
    $this->get('/admin/clientes/novo?cnpj=59.854.927/0001-31')->assertOk()->assertSee('CNPJ não encontrado na Receita Federal. Preencha os dados à mão.');
    BrasilApiFake::down();
    $this->get('/admin/clientes/novo?cnpj=59.854.927/0001-31')->assertOk()->assertSee('Receita Federal indisponível agora');
    $this->get('/admin/clientes/novo?cnpj=123')->assertOk()->assertSee('CNPJ inválido');
});

it('edits registration and plan, auditing each part apart', function () {
    $this->post('/admin/clientes', clientPayload());
    $tenant = Tenant::query()->sole();

    $this->get("/admin/clientes/{$tenant->id}/editar")->assertOk()->assertDontSee('Gestor do cliente');
    $this->put("/admin/clientes/{$tenant->id}", clientPayload([
        'legal_name' => 'Câmara Municipal de Monções (SP)', 'plan' => 'personalizado', 'max_users' => '8', 'max_analyses_per_year' => 'sem_limite',
        'subscription_status' => 'ativo', 'manager_name' => null, 'manager_email' => null,
    ]))->assertRedirect("/admin/clientes/{$tenant->id}")->assertSessionHas('status', 'Cliente atualizado.');

    $tenant->refresh();
    expect($tenant->legal_name)->toBe('Câmara Municipal de Monções (SP)')
        ->and($tenant->plan)->toBe(SubscriptionPlan::Custom)
        ->and($tenant->max_users)->toBe(8)
        ->and($tenant->max_analyses_per_year)->toBeNull()
        ->and($tenant->subscriptionStatus())->toBe(SubscriptionStatus::Active);

    $logs = AuditLog::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->orderBy('id')->get()->keyBy(fn ($l) => $l->action->value);
    expect($logs['cliente_alterado']->changes)->toBe(['legal_name' => ['from' => 'Câmara Municipal de Monções', 'to' => 'Câmara Municipal de Monções (SP)']])
        ->and($logs['plano_alterado']->changes)->toMatchArray([
            'plan' => ['from' => 'camara', 'to' => 'personalizado'],
            'max_users' => ['from' => 4, 'to' => 8],
            'max_analyses_per_year' => ['from' => 15, 'to' => null],
            'subscription_status' => ['from' => 'em_teste', 'to' => 'ativo'],
        ]);

    // Saving without changes adds nothing.
    $before = AuditLog::withoutGlobalScope(TenantScope::class)->count();
    $this->put("/admin/clientes/{$tenant->id}", clientPayload(['legal_name' => 'Câmara Municipal de Monções (SP)', 'plan' => 'personalizado', 'max_users' => '8', 'max_analyses_per_year' => 'sem_limite', 'subscription_status' => 'ativo', 'manager_name' => null, 'manager_email' => null]));
    expect(AuditLog::withoutGlobalScope(TenantScope::class)->count())->toBe($before);
});

it('lists the clients with search, filters and the use against the plan', function () {
    Carbon::setTestNow('2026-12-12 10:00:00');
    $council = Tenant::factory()->publicBody(PublicBodySubtype::CityCouncil)->create(['legal_name' => 'Câmara de Alfa', 'city' => 'Alfa']);
    $council->forceFill(['plan' => SubscriptionPlan::CityCouncil, 'max_users' => 4, 'max_analyses_per_year' => 15])->save();
    User::factory()->manager()->for($council)->count(2)->create();
    $suspended = Tenant::factory()->create(['legal_name' => 'Prefeitura de Beta']);
    $suspended->forceFill(['subscription_status' => SubscriptionStatus::Suspended])->save();
    $expired = Tenant::factory()->create(['legal_name' => 'Prefeitura de Gama']);
    $expired->forceFill(['subscription_status' => SubscriptionStatus::Active, 'subscription_ends_on' => '2026-11-30'])->save();

    $this->get('/admin/clientes')->assertOk()->assertSeeInOrder(['Câmara de Alfa', 'Prefeitura de Beta', 'Prefeitura de Gama'])
        ->assertSee('2 / 4')->assertSee('0 / 15');
    $this->get('/admin/clientes?q=beta')->assertOk()->assertSee('Prefeitura de Beta')->assertDontSee('Câmara de Alfa');
    $this->get('/admin/clientes?q='.substr($council->cnpj, 0, 8))->assertOk()->assertSee('Câmara de Alfa')->assertDontSee('Prefeitura de Beta');
    $this->get('/admin/clientes?situacao=suspenso')->assertOk()->assertSee('Prefeitura de Beta')->assertDontSee('Prefeitura de Gama');
    $this->get('/admin/clientes?situacao=vencido')->assertOk()->assertSee('Prefeitura de Gama')->assertDontSee('Prefeitura de Beta');
    $this->get('/admin/clientes?plano=camara')->assertOk()->assertSee('Câmara de Alfa')->assertDontSee('Prefeitura de Gama');
    $this->get('/admin/clientes?q=inexistente')->assertOk()->assertSee('Nenhum cliente encontrado');
});

it('shows the platform dashboard: clients by situation, subscriptions ending in 30 days, AI use per client', function () {
    Carbon::setTestNow('2026-12-12 10:00:00');
    $ending = Tenant::factory()->create(['legal_name' => 'Prefeitura que Vence']);
    $ending->forceFill(['subscription_status' => SubscriptionStatus::Trial, 'subscription_ends_on' => '2026-12-31'])->save();
    $later = Tenant::factory()->create(['legal_name' => 'Prefeitura Tranquila']);
    $later->forceFill(['subscription_ends_on' => '2027-06-30'])->save();
    $off = Tenant::factory()->create(['legal_name' => 'Prefeitura Suspensa']);
    $off->forceFill(['subscription_status' => SubscriptionStatus::Suspended, 'subscription_ends_on' => '2026-12-20'])->save();

    // AI use: one document with tokens this month (only for the client that has it).
    $uploader = User::factory()->for($ending)->create();
    app(TenantContext::class)->runAs($ending, fn () => (new ContractDocument)->forceFill([
        'type' => 'contrato', 'disk' => 'local', 'path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime_type' => 'application/pdf',
        'size' => 10, 'sha256' => str_repeat('a', 64), 'extraction_status' => 'concluida', 'uploaded_by' => $uploader->id,
        'input_tokens' => 100000, 'output_tokens' => 8000, 'cache_read_tokens' => 0, 'cache_creation_tokens' => 0,
    ])->save());

    $this->get('/admin')->assertOk()
        ->assertSee('Painel da plataforma')
        ->assertSeeInOrder(['Vencendo em 30 dias', 'Prefeitura que Vence', '31/12/2026', '19 dia(s)'])
        ->assertDontSee('Prefeitura Tranquila</a>', false)
        ->assertSeeInOrder(['Uso de IA por cliente', 'Prefeitura que Vence']);

    $html = $this->get('/admin')->getContent();
    expect($html)->toMatch('/data-testid="adm-situacao-em_teste">.*?>\s*1\s*</s')
        ->and($html)->toMatch('/data-testid="adm-situacao-suspenso">.*?>\s*1\s*</s')
        ->and($html)->toMatch('/data-testid="adm-situacao-ativo">.*?>\s*1\s*</s')
        ->and(substr_count($html, 'Prefeitura Suspensa'))->toBe(0); // suspended: not in "ending soon", no AI use
});
