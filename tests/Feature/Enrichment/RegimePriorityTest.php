<?php

use App\Domain\Extraction\ContractExtractor;
use App\Models\ContractDocument;
use App\Models\ExtractedField;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BrasilApiFake;
use Tests\Support\FakeContractExtractor;

/*
| Regime of the contractor: usuário > Receita (Simples/MEI) > BDI do contrato > ECF > IA.
| The fake contract has PIS 1,65 + Cofins 7,60 in the BDI (→ lucro real) and the AI reads lucro real.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->user = actingAsTenantUser();
    $this->travelTo('2026-12-11 10:00:00');
});

function draftWith(array $overrides = []): int
{
    app()->instance(ContractExtractor::class, FakeContractExtractor::with($overrides));
    $id = test()->postJson('/api/contract-documents', ['file' => FakeContractExtractor::upload(uniqid()), 'type' => 'contrato'])->assertAccepted()->json('data.id');

    return ContractDocument::findOrFail($id)->contract_id;
}

function regimeOf(int $contractId): array
{
    return collect(test()->getJson("/api/contracts/{$contractId}/fields")->json('data'))->firstWhere('field', 'contractor_tax_regime');
}

function regimeAlerts(int $contractId): array
{
    return collect(test()->getJson("/api/contracts/{$contractId}/fields")->json('meta.alerts'))->pluck('message', 'code')->all();
}

it('Receita (MEI) beats the BDI, the ECF and the AI', function () {
    BrasilApiFake::answer(BrasilApiFake::mei());

    expect(regimeOf(draftWith()))->toMatchArray(['value' => 'mei', 'source' => 'receita', 'confidence' => 'alta']);
});

it('BDI beats the ECF and the AI: suggested by the BDI, medium confidence', function () {
    BrasilApiFake::answer(BrasilApiFake::company(['regime_tributario' => [['ano' => 2024, 'forma_de_tributacao' => 'LUCRO REAL']]]));

    $regime = regimeOf(draftWith(['contractor_tax_regime' => 'lucro_presumido']));

    expect($regime)->toMatchArray(['value' => 'lucro_real', 'source' => 'bdi', 'source_label' => 'Sugerido pelo BDI do contrato', 'confidence' => 'media'])
        ->and($regime['source_detail'])->toBe('PIS (1,65%) + Cofins (7,6%) no BDI = 9,25% (alíquota nominal), regime não cumulativo de PIS/Cofins: sugere lucro real')
        ->and($regime['ai']['value'])->toBe('lucro_presumido');
});

it('flags BDI × ECF divergence (BDI wins)', function () {
    BrasilApiFake::answer(BrasilApiFake::company(['regime_tributario' => [['ano' => 2024, 'forma_de_tributacao' => 'LUCRO PRESUMIDO']]]));

    $id = draftWith();

    expect(regimeOf($id)['source'])->toBe('bdi')
        ->and(regimeAlerts($id)['bdi_ecf_diverge'])->toContain('O BDI do contrato sugere Lucro real, mas a ECF entregue à Receita indica Lucro presumido');
});

it('ECF beats the AI: origin receita_ecf, low confidence, year in the detail', function () {
    BrasilApiFake::answer(BrasilApiFake::company());

    $regime = regimeOf(draftWith(['pis_rate' => null, 'cofins_rate' => null, 'contractor_tax_regime' => 'lucro_presumido']));

    expect($regime)->toMatchArray(['value' => 'lucro_real', 'source' => 'receita_ecf', 'confidence' => 'baixa'])
        ->and($regime['source_detail'])->toContain('ECF do ano-calendário 2024: LUCRO REAL')
        ->and($regime['revisions'][1])->toMatchArray(['source' => 'receita_ecf', 'confidence' => 'baixa', 'new_value' => 'lucro_real']);
});

it('falls back to the AI when no other source indicates the regime', function () {
    BrasilApiFake::answer(404);

    expect(regimeOf(draftWith(['pis_rate' => null, 'cofins_rate' => null, 'contractor_tax_regime' => 'lucro_presumido'])))
        ->toMatchArray(['value' => 'lucro_presumido', 'source' => 'ia', 'confidence' => 'alta']);
});

it('keeps the user value above everything, flagging a divergence', function () {
    BrasilApiFake::answer(BrasilApiFake::company());
    $id = draftWith();

    $this->patchJson("/api/contracts/{$id}/fields/contractor_tax_regime", ['value' => 'lucro_presumido'])->assertOk();

    expect(regimeOf($id))->toMatchArray(['value' => 'lucro_presumido', 'source' => 'usuario'])
        ->and(regimeAlerts($id)['regime_diverges_from_sources'])->toContain('difere do indicado por Sugerido pelo BDI do contrato (Lucro real)');
});

it('re-resolves when the user corrects the BDI rates', function () {
    BrasilApiFake::answer(BrasilApiFake::company(['regime_tributario' => []]));
    $id = draftWith(['contractor_tax_regime' => null]);
    expect(regimeOf($id)['value'])->toBe('lucro_real');

    $this->patchJson("/api/contracts/{$id}/fields/pis_rate", ['value' => null])->assertOk();
    $this->patchJson("/api/contracts/{$id}/fields/cofins_rate", ['value' => null])->assertOk();
    $this->patchJson("/api/contracts/{$id}/fields/pis_cofins_rate", ['value' => '3,65'])->assertOk();

    expect(regimeOf($id))->toMatchArray(['value' => 'lucro_presumido', 'source' => 'bdi'])
        ->and(regimeOf($id)['source_detail'])->toContain('PIS + Cofins no BDI = 3,65%, regime cumulativo');
});

it('keeps the last good Receita answer when the BrasilAPI goes down', function () {
    BrasilApiFake::answer(BrasilApiFake::mei());
    $id = draftWith();

    BrasilApiFake::down();
    $this->postJson("/api/contracts/{$id}/enrich?fresh=1")
        ->assertOk()
        ->assertJsonPath('data.enrichment.cnpj.status', 'indisponivel')
        ->assertJsonPath('data.enrichment.cnpj.data.mei.opted', true);

    expect(regimeOf($id))->toMatchArray(['value' => 'mei', 'source' => 'receita'])
        ->and(regimeAlerts($id)['registry_unavailable'])->toContain('Mantidos os dados da consulta de 11/12/2026');
});

it('mentions the CPRB without modelling it', function () {
    BrasilApiFake::answer(BrasilApiFake::company());

    $id = draftWith(['cprb_rate' => '4.5000']);

    expect(ExtractedField::where('contract_id', $id)->where('field', 'cprb_rate')->value('value'))->toBe('4.5000');
});
