<?php

use App\Domain\Extraction\ContractExtractor;
use App\Enums\ContractStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| Contracts analyzed per year: a new contract over the limit is refused
| (review and analysis, web and API); re-running one already counted in the
| year is free. No limit = no block.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TaxParameterSeeder::class);
    BrasilApiFake::answer(BrasilApiFake::company());
    // Another contract number than the one already analyzed (015/2024).
    app()->instance(ContractExtractor::class, FakeContractExtractor::with(['number' => '020/2026']));

    $this->tenant = Tenant::factory()->create();
    $this->analyst = User::factory()->analyst()->for($this->tenant)->create();
    $this->counted = webAnalyzedContract($this->tenant); // 1 contract analyzed this year
    $this->tenant->forceFill(['max_analyses_per_year' => 1])->save();
});

it('refuses to review a new contract when the year is full, and re-runs the counted one', function () {
    $draft = platformDraft($this->tenant, $this->analyst);
    platformConfirmFields($draft, $this->analyst);
    signIn($this->analyst);

    $message = 'Limite do plano atingido: 1 de 1 contratos analisados em '.now()->year.'. Contratos já analisados no ano podem ser reanalisados; para analisar outros, fale com o suporte do Equilibra.gov para ampliar o plano.';
    $this->post("/contratos/{$draft->id}/conferir")->assertSessionHas('error', $message);
    expect($draft->refresh()->status)->toBe(ContractStatus::Draft)->and($draft->analyses()->count())->toBe(0);

    $this->post("/contratos/{$this->counted->id}/analises")->assertRedirect("/contratos/{$this->counted->id}#veredito");
    expect($this->counted->analyses()->distinct()->count('run_uuid'))->toBe(2);

    $this->get('/')->assertOk();
    // Raising the limit unblocks it.
    $this->tenant->forceFill(['max_analyses_per_year' => 2])->save();
    $this->post("/contratos/{$draft->id}/conferir")->assertRedirect("/contratos/{$draft->id}#veredito");
});

it('applies the same limit on the API', function () {
    $draft = platformDraft($this->tenant, $this->analyst);
    platformConfirmFields($draft, $this->analyst);
    Sanctum::actingAs($this->analyst);

    $this->postJson("/api/contracts/{$draft->id}/review")->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Limite do plano atingido: 1 de 1'));
    $this->postJson("/api/contracts/{$this->counted->id}/analyses")->assertCreated();
});

it('counts the year: last year\'s analyses do not use this year\'s limit', function () {
    app(TenantContext::class)->runAs($this->tenant, fn () => $this->counted->analyses()->update(['created_at' => now()->subYear()]));
    $draft = platformDraft($this->tenant, $this->analyst);
    platformConfirmFields($draft, $this->analyst);
    signIn($this->analyst);

    $this->post("/contratos/{$draft->id}/conferir")->assertRedirect("/contratos/{$draft->id}#veredito");
});

it('does not block without a limit', function () {
    $this->tenant->forceFill(['max_analyses_per_year' => null])->save();
    $draft = platformDraft($this->tenant, $this->analyst);
    platformConfirmFields($draft, $this->analyst);
    signIn($this->analyst);

    $this->post("/contratos/{$draft->id}/conferir")->assertRedirect("/contratos/{$draft->id}#veredito");
});
