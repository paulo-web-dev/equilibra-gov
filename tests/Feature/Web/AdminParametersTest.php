<?php

use App\Models\Analysis;
use App\Models\Contract;
use App\Models\MunicipalParameter;
use App\Models\ParameterRevision;
use App\Models\Supplier;
use App\Models\TaxParameter;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Services\Admin\AffectedAnalyses;
use App\Services\Contracts\ContractAnalyzer;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
| Admin screens of the global parameters (parametros_tributarios and
| parametros_municipais): super admin only (platform, no tenant), every change in the history.
*/

beforeEach(function () {
    $this->seed(TaxParameterSeeder::class);
    DB::table('municipalities')->insert([
        ['ibge_code' => '3531001', 'name' => 'Monções', 'state' => 'SP', 'search_name' => 'moncoes'],
        ['ibge_code' => '3550308', 'name' => 'São Paulo', 'state' => 'SP', 'search_name' => 'sao paulo'],
    ]);
    $tenant = Tenant::factory()->create();
    $this->admin = User::factory()->superAdmin()->create(['name' => 'Ana Admin']);
    $this->user = User::factory()->manager()->for($tenant)->create();
    $this->senado = TaxParameter::query()->where('scenario', 'principal')->orderBy('valid_from')->firstOrFail();
});

function taxPayload(TaxParameter $p, array $overrides = []): array
{
    return [
        'scenario' => $p->scenario->value,
        'description' => $p->description,
        'valid_from' => $p->valid_from->toDateString(),
        'valid_until' => $p->valid_until?->toDateString(),
        'cbs_rate' => '10,4',
        'ibs_rate' => '0,1',
        'government_purchase_reducer' => '39,7',
        'iss_icms_factor' => '100',
        'normative_status' => $p->normative_status->value,
        'legal_source' => $p->legal_source,
        ...$overrides,
    ];
}

it('is closed to the common profile (403) and to guests', function () {
    $this->actingAs($this->user, 'web');

    foreach (['/admin/parametros-tributarios', '/admin/parametros-tributarios/novo', "/admin/parametros-tributarios/{$this->senado->id}", '/admin/parametros-municipais', '/admin/parametros-municipais/novo'] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->put("/admin/parametros-tributarios/{$this->senado->id}", taxPayload($this->senado, ['cbs_rate' => '20']))->assertForbidden();
    expect($this->senado->refresh()->cbs_rate)->toBe('10.4000');

    $this->get('/')->assertOk()->assertDontSee('Parâmetros tributários')->assertDontSee(route('admin.tax.index'), false);

    auth()->logout();
    $this->get('/admin/parametros-tributarios')->assertRedirect('/entrar');
});

it('edits a tax parameter and records who, when and the previous value', function () {
    $this->actingAs($this->admin, 'web');
    // The super admin has no tenant: the home is the ADM module.
    $this->get('/')->assertRedirect(route('admin.dashboard'));
    $this->get('/admin')->assertOk()->assertSee(route('admin.tax.index'), false);
    $this->get('/admin/parametros-tributarios')->assertOk()->assertSee('Parâmetros tributários')->assertSee('10,40%');

    $this->put("/admin/parametros-tributarios/{$this->senado->id}", taxPayload($this->senado, ['cbs_rate' => '10,5', 'normative_status' => 'vigente']))
        ->assertRedirect("/admin/parametros-tributarios/{$this->senado->id}")
        ->assertSessionHas('status');

    expect($this->senado->refresh()->cbs_rate)->toBe('10.5000');
    $revision = ParameterRevision::sole();
    expect($revision->parameter_table)->toBe('parametros_tributarios')
        ->and($revision->parameter_id)->toBe($this->senado->id)
        ->and($revision->user_id)->toBe($this->admin->id)
        ->and($revision->action)->toBe('alterado')
        ->and($revision->changes)->toBe([
            'cbs_rate' => ['from' => '10.4000', 'to' => '10.5000'],
            'normative_status' => ['from' => 'pendente_promulgacao', 'to' => 'vigente'],
        ]);

    $this->get("/admin/parametros-tributarios/{$this->senado->id}")->assertOk()
        ->assertSeeInOrder(['Histórico deste parâmetro', 'Ana Admin', 'alterado', 'CBS (%)', '10,4', '10,5']);

    // Saving again without changes records nothing.
    $this->put("/admin/parametros-tributarios/{$this->senado->id}", taxPayload($this->senado, ['cbs_rate' => '10,5', 'normative_status' => 'vigente']));
    expect(ParameterRevision::count())->toBe(1);
});

it('refuses invalid values and overlapping validity, in Portuguese', function () {
    $this->actingAs($this->admin, 'web');

    $this->put("/admin/parametros-tributarios/{$this->senado->id}", taxPayload($this->senado, ['cbs_rate' => '120']))
        ->assertSessionHasErrors('cbs_rate');
    $this->put("/admin/parametros-tributarios/{$this->senado->id}", taxPayload($this->senado, ['cbs_rate' => 'dez']))
        ->assertSessionHasErrors(['cbs_rate' => 'Informe um percentual entre 0 e 100, com até quatro casas decimais (ex.: 10,4).']);

    // A second Senado parameter overlapping the existing one.
    $this->post('/admin/parametros-tributarios', taxPayload($this->senado, ['description' => 'Sobreposto']))->assertSessionHasErrors('parameter');
    expect(session('errors')->first('parameter'))->toContain('vigência sobreposta');

    expect(ParameterRevision::count())->toBe(0)->and($this->senado->refresh()->cbs_rate)->toBe('10.4000');
});

it('creates a new validity and records the creation', function () {
    $this->actingAs($this->admin, 'web');
    // The seeded 2027 parameter ends on 31/12/2027: 2028 starts right after it.
    [$from, $until] = ['2028-01-01', '2028-12-31'];

    $this->post('/admin/parametros-tributarios', taxPayload($this->senado, ['valid_from' => $from, 'valid_until' => $until, 'description' => '2028 (estimativa)', 'cbs_rate' => '8,8', 'normative_status' => 'estimativa']))
        ->assertSessionHasNoErrors()->assertRedirect();

    $created = TaxParameter::query()->where('description', '2028 (estimativa)')->sole();
    expect($created->cbs_rate)->toBe('8.8000')
        ->and(ParameterRevision::query()->where('parameter_id', $created->id)->value('action'))->toBe('criado');
});

it('creates and edits the ISS rule of a municipality from the IBGE list', function () {
    $this->actingAs($this->admin, 'web');

    $this->post('/admin/parametros-municipais', ['ibge_city_code' => '3531001', 'iss_includes_ibs_cbs' => '0', 'iss_rule_confirmed' => '1', 'legal_source' => 'Ofício da Fazenda municipal'])
        ->assertRedirect();
    $rule = MunicipalParameter::sole();
    expect($rule->city)->toBe('Monções')->and($rule->state)->toBe('SP')
        ->and($rule->iss_includes_ibs_cbs)->toBeFalse()->and($rule->iss_rule_confirmed)->toBeTrue();

    $this->put("/admin/parametros-municipais/{$rule->id}", ['ibge_city_code' => '3531001', 'iss_includes_ibs_cbs' => '1', 'iss_rule_confirmed' => '0', 'legal_source' => 'Ofício da Fazenda municipal'])
        ->assertRedirect();

    expect(ParameterRevision::query()->orderBy('id')->pluck('action')->all())->toBe(['criado', 'alterado'])
        ->and(ParameterRevision::query()->latest('id')->first()->changes)->toBe([
            'iss_includes_ibs_cbs' => ['from' => false, 'to' => true],
            'iss_rule_confirmed' => ['from' => true, 'to' => false],
        ]);

    $this->get("/admin/parametros-municipais/{$rule->id}")->assertOk()->assertSee('Monções/SP')->assertSee('ISS com IBS/CBS na base');
    $this->get('/admin/parametros-municipais')->assertOk()->assertSee('Com IBS/CBS na base');

    $this->post('/admin/parametros-municipais', ['ibge_city_code' => '3531001', 'iss_includes_ibs_cbs' => '1'])
        ->assertSessionHasErrors(['ibge_city_code' => 'Já existe regra para este município.']);
    $this->post('/admin/parametros-municipais', ['ibge_city_code' => '9999999', 'iss_includes_ibs_cbs' => '1'])
        ->assertSessionHasErrors(['ibge_city_code' => 'Código IBGE não encontrado na lista de municípios.']);
});

it('creates, deactivates and reactivates the super admin from the terminal', function () {
    Notification::fake();

    $this->artisan('equilibra:admin', ['email' => 'nova@plataforma.test', '--nome' => 'Nova Admin'])
        ->expectsOutputToContain('Link para definir a senha')->assertSuccessful();
    $created = User::query()->where('email', 'nova@plataforma.test')->firstOrFail();
    expect($created->isSuperAdmin())->toBeTrue()
        ->and($created->tenant_id)->toBeNull()
        ->and($created->isPendingInvitation())->toBeTrue();
    Notification::assertSentTo($created, UserInvitation::class);

    $this->artisan('equilibra:admin', ['email' => 'nova@plataforma.test', '--remover' => true])->assertSuccessful();
    expect($created->refresh()->isDeactivated())->toBeTrue();
    $this->artisan('equilibra:admin', ['email' => 'nova@plataforma.test'])->assertSuccessful();
    expect($created->refresh()->isDeactivated())->toBeFalse();

    // A client's e-mail never becomes the platform's; the last active super admin stays.
    $this->artisan('equilibra:admin', ['email' => $this->user->email])->assertFailed();
    expect($this->user->refresh()->isSuperAdmin())->toBeFalse();
    $this->artisan('equilibra:admin', ['email' => 'ninguem@teste.test', '--remover' => true])->assertFailed();
    $created->forceFill(['deactivated_at' => now()])->save();
    $this->artisan('equilibra:admin', ['email' => $this->admin->email, '--remover' => true])->assertFailed();
});

describe('redo the affected analyses', function () {
    beforeEach(function () {
        // Two tenants, each with a reviewed contract analyzed with the seeded 2027 parameters.
        $this->contracts = collect([Tenant::factory()->create(), Tenant::factory()->create()])->map(function (Tenant $tenant, int $i) {
            return app(TenantContext::class)->runAs($tenant, function () use ($i) {
                $supplier = Supplier::factory()->create(['tax_regime' => 'lucro_real']);
                $contract = Contract::factory()->for($supplier)->create([
                    'number' => "AF-{$i}/2026",
                    'starts_on' => '2026-01-01',
                    'ends_on' => '2027-12-31',
                    'monthly_value' => '10000.00',
                    'total_value' => '240000.00',
                    'iss_rate' => '5.0000',
                    'materials_share' => '10.0000',
                    'ibge_city_code' => $i === 0 ? '3531001' : '3550308',
                ]);
                app(ContractAnalyzer::class)->run($contract);

                return $contract;
            });
        });
    });

    it('lists the contracts, in every tenant, whose latest analysis used the tax parameter, and redoes them', function () {
        $this->actingAs($this->admin, 'web');

        $this->get("/admin/parametros-tributarios/{$this->senado->id}")->assertOk()
            ->assertSeeInOrder(['Análises afetadas', '2 contratos conferidos', 'em 2 órgãos', 'Refazer análises afetadas']);

        $runsBefore = Analysis::withoutGlobalScopes()->distinct()->count('run_uuid');
        $this->post("/admin/parametros-tributarios/{$this->senado->id}/refazer-analises")
            ->assertRedirect("/admin/parametros-tributarios/{$this->senado->id}")
            ->assertSessionHas('status', 'Análises refeitas: 2 contrato(s).');

        // Append-only: one new run per contract, in its own tenant, by the admin.
        expect(Analysis::withoutGlobalScopes()->distinct()->count('run_uuid'))->toBe($runsBefore + 2)
            ->and(Analysis::withoutGlobalScopes()->latest('id')->first()->created_by)->toBe($this->admin->id)
            ->and(Analysis::withoutGlobalScopes()->whereIn('contract_id', $this->contracts->pluck('id'))->pluck('tenant_id')->unique()->sort()->values()->all())
            ->toBe($this->contracts->pluck('tenant_id')->sort()->values()->all());
    });

    it('takes a new validity as affecting the contracts still in force when it starts', function () {
        $affected = app(AffectedAnalyses::class);
        $new = TaxParameter::query()->create([
            ...$this->senado->only(['scenario', 'normative_status', 'legal_source', 'cbs_rate', 'ibs_rate', 'government_purchase_reducer', 'iss_icms_factor']),
            'description' => '2028',
            'valid_from' => '2028-01-01',
            'valid_until' => '2028-12-31',
        ]);

        // Both end on 31/12/2027: the 2028 parameter changes nothing for them.
        expect($affected->forTax($new))->toHaveCount(0);

        Contract::withoutGlobalScopes()->whereKey($this->contracts[1]->id)->update(['ends_on' => '2028-06-30']);
        expect($affected->forTax($new)->pluck('id')->all())->toBe([$this->contracts[1]->id]);

        // The TCU 2027 parameter (other scenario) still covers both, through its own rows.
        expect($affected->forTax(TaxParameter::query()->where('scenario', 'alternativo')->firstOrFail())->pluck('id')->sort()->values()->all())
            ->toBe($this->contracts->pluck('id')->sort()->values()->all());
    });

    it('lists the contracts of the municipality of an ISS rule', function () {
        $this->actingAs($this->admin, 'web');
        $this->post('/admin/parametros-municipais', ['ibge_city_code' => '3531001', 'iss_includes_ibs_cbs' => '0', 'iss_rule_confirmed' => '1']);
        $rule = MunicipalParameter::sole();

        $this->get("/admin/parametros-municipais/{$rule->id}")->assertOk()->assertSee('1 contrato conferido');
        $this->post("/admin/parametros-municipais/{$rule->id}/refazer-analises")
            ->assertSessionHas('status', 'Análises refeitas: 1 contrato(s).');

        // The new run of the Monções contract uses the rule just registered.
        $latest = Analysis::withoutGlobalScopes()->where('contract_id', $this->contracts[0]->id)->latest('id')->first();
        expect(json_encode($latest->inputs))->toContain('3531001');
    });

    it('is closed to the common profile', function () {
        $this->actingAs($this->user, 'web');
        $this->post("/admin/parametros-tributarios/{$this->senado->id}/refazer-analises")->assertForbidden();
        expect(Analysis::withoutGlobalScopes()->distinct()->count('run_uuid'))->toBe(2);
    });

    it('says when there is nothing to redo', function () {
        $this->actingAs($this->admin, 'web');
        $this->post('/admin/parametros-municipais', ['ibge_city_code' => '3550308', 'iss_includes_ibs_cbs' => '1']);
        $rule = MunicipalParameter::sole();
        Contract::withoutGlobalScopes()->where('ibge_city_code', '3550308')->update(['ibge_city_code' => null]);

        $this->get("/admin/parametros-municipais/{$rule->id}")->assertSee('Nenhum contrato conferido tem análise que dependa deste parâmetro.');
        $this->post("/admin/parametros-municipais/{$rule->id}/refazer-analises")->assertSessionHas('status', 'Nenhuma análise a refazer.');
    });
});
