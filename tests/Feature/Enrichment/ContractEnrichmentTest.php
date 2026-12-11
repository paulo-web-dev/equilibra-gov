<?php

use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\FieldCatalog;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\ExtractedField;
use App\Models\Municipality;
use App\Models\Tenant;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| Enrichment after the extraction (no AI): Receita via BrasilAPI (faked) and
| the IBGE list. The fake extractor reads a cleaning contract: CNPJ
| 11.222.333/0001-81, lucro real, Campinas/SP, proposal of 10/06/2024.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TaxParameterSeeder::class);
    $this->user = actingAsTenantUser();
    $this->travelTo('2026-12-11 10:00:00');

    foreach ([
        ['3509502', 'Campinas', 'SP'], ['3549904', 'São José dos Campos', 'SP'], ['3545803', "Santa Bárbara d'Oeste", 'SP'],
        ['3550308', 'São Paulo', 'SP'], ['2201903', 'Bom Jesus', 'PI'], ['2401701', 'Bom Jesus', 'RN'],
        ['2502201', 'Bom Jesus', 'PB'], ['4202537', 'Bom Jesus', 'SC'], ['4302303', 'Bom Jesus', 'RS'],
    ] as [$code, $name, $state]) {
        Municipality::create(['ibge_code' => $code, 'name' => $name, 'state' => $state]);
    }
});

/** Uploads a contract read by the fake extractor (with overrides) and returns the draft id. */
function extractDraft(array $overrides = []): int
{
    app()->instance(ContractExtractor::class, FakeContractExtractor::with($overrides));

    $id = test()->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload(uniqid()), 'type' => 'contrato'])
        ->assertAccepted()->json('data.id');

    return ContractDocument::findOrFail($id)->contract_id;
}

function field(int $contractId, string $key): ExtractedField
{
    return ExtractedField::where('contract_id', $contractId)->where('field', $key)->sole();
}

function alertsOf(int $contractId): array
{
    return collect(test()->getJson("/api/contracts/{$contractId}/fields")->assertOk()->json('meta.alerts'))->pluck('message', 'code')->all();
}

describe('CNPJ in the Receita (BrasilAPI)', function () {
    it('fills MEI over the regime read by the AI, with source and date, and keeps the AI answer', function () {
        BrasilApiFake::answer(BrasilApiFake::mei());

        $id = extractDraft();
        $regime = field($id, 'contractor_tax_regime');

        expect($regime->value)->toBe('mei')
            ->and($regime->source->value)->toBe('receita')
            ->and($regime->source_detail)->toBe('MEI desde 18/07/2024, segundo a Receita Federal via BrasilAPI (consulta em 11/12/2026)')
            ->and($regime->ai_value)->toBe('lucro_real')
            ->and($regime->isReviewed())->toBeFalse();

        $this->getJson("/api/contracts/{$id}/fields")
            ->assertJsonPath('meta.enrichment.cnpj.status', 'consultado')
            ->assertJsonPath('meta.enrichment.cnpj.data.mei.since', '2024-07-18')
            ->assertJsonPath('meta.enrichment.cnpj.data.consulted_at', fn ($v) => str_starts_with($v, '2026-12-11'));

        expect(alertsOf($id))->toHaveKeys(['regime_ai_overridden', 'regime_changed_after_proposal'])
            ->and(alertsOf($id)['regime_changed_after_proposal'])->toContain('18/07/2024, posterior à proposta (10/06/2024)');
    });

    it('fills Simples Nacional', function () {
        BrasilApiFake::answer(BrasilApiFake::simples());

        $id = extractDraft(['proposal_date' => '2024-06-10']);

        expect(field($id, 'contractor_tax_regime')->value)->toBe('simples_nacional')
            ->and(alertsOf($id))->not->toHaveKey('regime_changed_after_proposal');
    });

    it('outside the Simples, keeps the regime read by the AI and asks the user to choose presumido × real', function () {
        BrasilApiFake::answer(BrasilApiFake::company());

        $id = extractDraft();

        expect(field($id, 'contractor_tax_regime')->value)->toBe('lucro_real')
            ->and(field($id, 'contractor_tax_regime')->source->value)->toBe('ia')
            ->and(alertsOf($id)['regime_choice_required'])
            ->toContain('não informa se a empresa é do lucro presumido ou do lucro real')
            ->toContain('ano-calendário 2024, a forma de tributação declarada foi LUCRO REAL');
    });

    it('outside the Simples and nothing read by the AI, leaves the regime empty', function () {
        BrasilApiFake::answer(BrasilApiFake::company());

        $id = extractDraft(['contractor_tax_regime' => null]);

        expect(field($id, 'contractor_tax_regime')->value)->toBeNull()
            ->and(alertsOf($id))->toHaveKey('regime_choice_required');
    });

    it('clears a Simples regime read by the AI when the Receita says otherwise', function () {
        BrasilApiFake::answer(BrasilApiFake::company());

        $id = extractDraft(['contractor_tax_regime' => 'simples_nacional']);
        $regime = field($id, 'contractor_tax_regime');

        expect($regime->value)->toBeNull()
            ->and($regime->source->value)->toBe('receita')
            ->and($regime->ai_value)->toBe('simples_nacional')
            ->and(alertsOf($id)['regime_ai_overridden'])->toContain('escolha entre lucro presumido e lucro real');
    });

    it('fills the legal name when the document has none, and flags a different one', function () {
        BrasilApiFake::answer(BrasilApiFake::company());
        $id = extractDraft(['contractor_name' => null]);

        expect(field($id, 'contractor_name')->value)->toBe('LIMPA BEM SERVICOS LTDA')
            ->and(field($id, 'contractor_name')->source->value)->toBe('receita');

        $other = extractDraft(['contractor_name' => 'Outra Empresa de Limpeza Ltda.', 'number' => '016/2024']);
        expect(field($other, 'contractor_name')->value)->toBe('Outra Empresa de Limpeza Ltda.')
            ->and(alertsOf($other))->toHaveKey('legal_name_differs');

        $same = extractDraft(['contractor_name' => 'Limpa Bem Serviços Ltda.', 'number' => '017/2024']);
        expect(alertsOf($same))->not->toHaveKey('legal_name_differs');
    });

    it('warns about a CNPJ that is not active', function () {
        BrasilApiFake::answer(BrasilApiFake::company(['descricao_situacao_cadastral' => 'INAPTA', 'data_situacao_cadastral' => '2021-04-15']));

        expect(alertsOf(extractDraft())['cnpj_not_active'])->toContain('INAPTA desde 15/04/2021');
    });

    it('flags a CNPJ the Receita does not know', function () {
        BrasilApiFake::answer(404);

        $id = extractDraft();

        expect(alertsOf($id)['cnpj_not_found'])->toContain('11.222.333/0001-81 não encontrado')
            ->and(field($id, 'contractor_tax_regime')->value)->toBe('lucro_real');
    });
});

describe('failures never break the flow', function () {
    it('keeps the draft when the BrasilAPI is down, and the user can retry', function () {
        BrasilApiFake::down();

        $id = extractDraft();

        expect(ContractDocument::sole()->extraction_status->value)->toBe('concluida')
            ->and(Contract::find($id)->isDraft())->toBeTrue()
            ->and(field($id, 'contractor_tax_regime')->value)->toBe('lucro_real')
            ->and(alertsOf($id)['registry_unavailable'])->toContain('Sem resposta da BrasilAPI no tempo limite');

        BrasilApiFake::answer(BrasilApiFake::mei());

        $this->postJson("/api/contracts/{$id}/enrich")
            ->assertOk()
            ->assertJsonPath('data.enrichment.cnpj.status', 'consultado');

        expect(field($id, 'contractor_tax_regime')->value)->toBe('mei');
    });

    it('turns an unexpected error into an alert and still lets the contract be reviewed', function () {
        app()->instance(CompanyRegistry::class, new class implements CompanyRegistry
        {
            public function find(string $cnpj, bool $fresh = false): never
            {
                throw new RuntimeException('falha inesperada');
            }
        });

        $id = extractDraft();

        $this->getJson("/api/contracts/{$id}/fields")
            ->assertJsonPath('meta.enrichment.cnpj.status', 'falhou')
            ->assertJsonPath('meta.enrichment.ibge.status', 'encontrado');
        expect(alertsOf($id)['enrichment_failed'])->toContain('falha inesperada');

        foreach (FieldCatalog::keys() as $key) {
            $this->patchJson("/api/contracts/{$id}/fields/{$key}", ['confirm' => true])->assertOk();
        }
        $this->postJson("/api/contracts/{$id}/review")->assertOk();
    });
});

describe('IBGE code from city + UF', function () {
    beforeEach(fn () => BrasilApiFake::answer(BrasilApiFake::company()));

    it('fills the code from city and UF, with source', function () {
        $id = extractDraft();
        $code = field($id, 'ibge_city_code');

        expect($code->value)->toBe('3509502')
            ->and($code->source->value)->toBe('ibge')
            ->and($code->source_detail)->toBe('IBGE: Campinas/SP')
            ->and($code->ai_value)->toBeNull();
    });

    it('ignores accents and case', function (string $city, string $state, string $expected) {
        expect(field(extractDraft(['city' => $city, 'state' => $state]), 'ibge_city_code')->value)->toBe($expected);
    })->with([
        ['SÃO JOSÉ DOS CAMPOS', 'SP', '3549904'],
        ['sao jose dos campos', 'SP', '3549904'],
        ['SANTA BARBARA D OESTE', 'SP', '3545803'],
    ]);

    it('leaves it to the user when the name is ambiguous (no UF)', function () {
        $id = extractDraft(['city' => 'Bom Jesus', 'state' => null]);

        expect(field($id, 'ibge_city_code')->value)->toBeNull()
            ->and(field($id, 'state')->value)->toBeNull()
            ->and(alertsOf($id)['city_ambiguous'])->toContain('Há 5 municípios chamados "Bom Jesus"')->toContain('Bom Jesus/RS (4302303)');

        $this->getJson("/api/contracts/{$id}/fields")->assertJsonCount(5, 'meta.enrichment.ibge.data.candidates');
    });

    it('fills code and UF when the name is unique in Brazil', function () {
        $id = extractDraft(['city' => "Santa Bárbara d'Oeste", 'state' => null]);

        expect(field($id, 'ibge_city_code')->value)->toBe('3545803')
            ->and(field($id, 'state')->value)->toBe('SP')
            ->and(field($id, 'state')->source->value)->toBe('ibge');
    });

    it('leaves it to the user when nothing matches', function () {
        $id = extractDraft(['city' => 'Cidade Que Não Existe', 'state' => 'SP']);

        expect(field($id, 'ibge_city_code')->value)->toBeNull()
            ->and(alertsOf($id)['city_not_found'])->toContain('"Cidade Que Não Existe/SP" não encontrado');
    });

    it('never overwrites a code read in the document, but flags a mismatch', function () {
        $id = extractDraft(['ibge_city_code' => '3550308']);

        expect(field($id, 'ibge_city_code')->value)->toBe('3550308')
            ->and(field($id, 'ibge_city_code')->source->value)->toBe('ia')
            ->and(alertsOf($id)['ibge_code_differs'])->toContain('não corresponde a Campinas/SP (3509502)');
    });

    it('says the municipalities table is empty instead of failing', function () {
        Municipality::query()->delete();

        expect(alertsOf(extractDraft()))->toHaveKey('municipalities_not_seeded');
    });
});

describe('user changes and audit', function () {
    beforeEach(fn () => BrasilApiFake::answer(BrasilApiFake::company()));

    it('re-runs the IBGE step when the user changes the city, and withdraws what no longer fits', function () {
        $id = extractDraft();

        $this->patchJson("/api/contracts/{$id}/fields/city", ['value' => 'São José dos Campos'])->assertOk();
        expect(field($id, 'ibge_city_code')->value)->toBe('3549904');

        $this->patchJson("/api/contracts/{$id}/fields/state", ['value' => null])->assertOk();
        $this->patchJson("/api/contracts/{$id}/fields/city", ['value' => 'Bom Jesus'])->assertOk();

        expect(field($id, 'ibge_city_code')->value)->toBeNull()
            ->and(alertsOf($id))->toHaveKey('city_ambiguous');
    });

    it('re-runs the CNPJ step when the user changes the CNPJ, but never touches a reviewed field', function () {
        $id = extractDraft();
        $this->patchJson("/api/contracts/{$id}/fields/contractor_tax_regime", ['confirm' => true])->assertOk();

        BrasilApiFake::answer(BrasilApiFake::mei(['cnpj' => '11444777000161']));
        $this->patchJson("/api/contracts/{$id}/fields/contractor_cnpj", ['value' => '11.444.777/0001-61'])->assertOk();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/11444777000161'));
        expect(field($id, 'contractor_tax_regime')->value)->toBe('lucro_real')
            ->and(alertsOf($id)['regime_diverges_from_registry'])->toContain('O regime conferido (Lucro real) diverge da Receita');
    });

    it('records the origin of every value: ia → receita → usuario', function () {
        BrasilApiFake::answer(BrasilApiFake::mei());
        $id = extractDraft();

        $this->patchJson("/api/contracts/{$id}/fields/contractor_tax_regime", ['value' => 'simples_nacional'])
            ->assertOk()
            ->assertJsonPath('data.source', 'usuario')
            ->assertJsonPath('data.source_label', 'Usuário')
            ->assertJsonPath('data.corrected', true)
            ->assertJsonPath('data.ai.value', 'lucro_real');

        $revisions = $this->getJson("/api/contracts/{$id}/fields")->json('data');
        $regime = collect($revisions)->firstWhere('field', 'contractor_tax_regime')['revisions'];

        expect(array_column($regime, 'source'))->toBe(['ia', 'receita', 'usuario'])
            ->and(array_column($regime, 'new_value'))->toBe(['lucro_real', 'mei', 'simples_nacional'])
            ->and(array_column($regime, 'user_id'))->toBe([null, null, $this->user->id])
            ->and($regime[0]['source_detail'])->toStartWith('Documento "contrato.pdf" (Contrato), p. 2')
            ->and($regime[1]['source_label'])->toBe('Receita Federal (via BrasilAPI)');

        $code = collect($revisions)->firstWhere('field', 'ibge_city_code');
        expect($code['source'])->toBe('ibge')
            ->and(array_column($code['revisions'], 'source'))->toBe(['ibge']);
    });

    it('accepting the Receita value again is not a correction', function () {
        BrasilApiFake::answer(BrasilApiFake::mei());
        $id = extractDraft();

        $this->patchJson("/api/contracts/{$id}/fields/contractor_tax_regime", ['value' => 'lucro_real'])->assertJsonPath('data.corrected', true);
        $this->patchJson("/api/contracts/{$id}/fields/contractor_tax_regime", ['value' => 'mei'])->assertJsonPath('data.corrected', false);
    });

    it('feeds the analysis: a MEI confirmed by the Receita is not calculable', function () {
        BrasilApiFake::answer(BrasilApiFake::mei());
        $id = extractDraft();

        foreach (FieldCatalog::keys() as $key) {
            $this->patchJson("/api/contracts/{$id}/fields/{$key}", ['confirm' => true])->assertOk();
        }

        $analysis = collect($this->postJson("/api/contracts/{$id}/review")->assertOk()->json('data.analyses'))->firstWhere('scenario', 'principal');

        expect($analysis['calculable'])->toBeFalse()
            ->and(Contract::find($id)->supplier->tax_regime->value)->toBe('mei')
            ->and(Contract::find($id)->ibge_city_code)->toBe('3509502');
    });
});

describe('enrich endpoint', function () {
    it('only runs on drafts and only for the tenant', function () {
        BrasilApiFake::answer(BrasilApiFake::company());
        $id = extractDraft();

        actingAsTenantUser(Tenant::factory()->create());
        $this->postJson("/api/contracts/{$id}/enrich")->assertNotFound();

        $reviewed = Contract::factory()->create();
        $this->postJson("/api/contracts/{$reviewed->id}/enrich")
            ->assertConflict()
            ->assertJsonPath('message', 'O enriquecimento automático só roda em contratos em rascunho.');
    });
});
