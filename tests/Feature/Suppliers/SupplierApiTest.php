<?php

use App\Enums\TaxRegime;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Support\Cnpj;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;

beforeEach(function () {
    $this->user = actingAsTenantUser();
    $this->otherTenant = Tenant::factory()->create();
});

function validSupplierPayload(array $overrides = []): array
{
    return array_merge([
        'cnpj' => '11.222.333/0001-81',
        'legal_name' => 'Limpeza Exemplo Ltda.',
        'trade_name' => 'Limpa Já',
        'tax_regime' => 'lucro_presumido',
        'city' => 'Campinas',
        'state' => 'SP',
    ], $overrides);
}

describe('create', function () {
    it('creates a supplier for the user tenant with a normalized CNPJ', function () {
        $this->postJson('/api/suppliers', validSupplierPayload())
            ->assertCreated()
            ->assertJsonPath('data.cnpj', '11.222.333/0001-81')
            ->assertJsonPath('data.tax_regime', 'lucro_presumido')
            ->assertJsonPath('data.tax_regime_label', 'Lucro presumido')
            ->assertJsonPath('data.opts_regular_ibs_cbs', null);

        $supplier = Supplier::sole();

        expect($supplier->cnpj)->toBe('11222333000181')
            ->and($supplier->tenant_id)->toBe($this->user->tenant_id);
    });

    it('accepts an alphanumeric CNPJ', function () {
        $base = '12ABC34501DE';
        $cnpj = $base.Cnpj::checkDigits($base);

        $this->postJson('/api/suppliers', validSupplierPayload(['cnpj' => Cnpj::format($cnpj)]))
            ->assertCreated()
            ->assertJsonPath('data.cnpj', Cnpj::format($cnpj));
    });

    it('allows an unknown tax regime, labelled as not informed', function () {
        $this->postJson('/api/suppliers', validSupplierPayload(['tax_regime' => null]))
            ->assertCreated()
            ->assertJsonPath('data.tax_regime', null)
            ->assertJsonPath('data.tax_regime_label', 'Não informado');
    });

    it('validates required fields with Portuguese messages', function () {
        $this->postJson('/api/suppliers', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'cnpj' => 'O campo CNPJ é obrigatório.',
                'legal_name' => 'O campo razão social é obrigatório.',
            ]);
    });

    it('rejects an invalid CNPJ', function (string $cnpj) {
        $this->postJson('/api/suppliers', validSupplierPayload(['cnpj' => $cnpj]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cnpj' => 'O campo CNPJ não é um CNPJ válido.']);
    })->with(['11.222.333/0001-82', '11111111111111', '123']);

    it('rejects an unknown tax regime', function () {
        $this->postJson('/api/suppliers', validSupplierPayload(['tax_regime' => 'lucro_imaginario']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tax_regime' => 'O valor informado em regime tributário é inválido.']);
    });

    it('rejects a duplicated CNPJ within the same tenant, masked or not', function () {
        Supplier::factory()->create(['cnpj' => '11222333000181']);

        $this->postJson('/api/suppliers', validSupplierPayload(['cnpj' => '11.222.333/0001-81']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cnpj' => 'Já existe um fornecedor com este CNPJ.']);
    });

    it('allows the same CNPJ in another tenant', function () {
        app(TenantContext::class)->runAs($this->otherTenant, fn () => Supplier::factory()->create(['cnpj' => '11222333000181']));

        $this->postJson('/api/suppliers', validSupplierPayload())->assertCreated();
    });
});

describe('regular IBS/CBS option (Simples Nacional)', function () {
    it('is accepted for Simples Nacional and MEI', function (string $regime) {
        $this->postJson('/api/suppliers', validSupplierPayload(['tax_regime' => $regime, 'opts_regular_ibs_cbs' => true]))
            ->assertCreated()
            ->assertJsonPath('data.opts_regular_ibs_cbs', true);
    })->with(['simples_nacional', 'mei']);

    it('is rejected for other regimes', function (?string $regime) {
        $this->postJson('/api/suppliers', validSupplierPayload(['tax_regime' => $regime, 'opts_regular_ibs_cbs' => false]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['opts_regular_ibs_cbs']);
    })->with(['lucro_presumido', 'lucro_real', null]);

    it('is checked against the stored regime on partial updates', function () {
        $supplier = Supplier::factory()->regime(TaxRegime::RealProfit)->create();

        $this->patchJson("/api/suppliers/{$supplier->id}", ['opts_regular_ibs_cbs' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['opts_regular_ibs_cbs']);
    });

    it('is cleared when the supplier leaves the Simples Nacional', function () {
        $supplier = Supplier::factory()->regime(TaxRegime::SimplesNacional, true)->create();

        $this->patchJson("/api/suppliers/{$supplier->id}", ['tax_regime' => 'lucro_real'])
            ->assertOk()
            ->assertJsonPath('data.opts_regular_ibs_cbs', null);

        expect($supplier->fresh()->opts_regular_ibs_cbs)->toBeNull();
    });

    it('is kept on unrelated partial updates', function () {
        $supplier = Supplier::factory()->regime(TaxRegime::SimplesNacional, true)->create();

        $this->patchJson("/api/suppliers/{$supplier->id}", ['trade_name' => 'Novo nome'])
            ->assertOk()
            ->assertJsonPath('data.opts_regular_ibs_cbs', true);
    });

    it('is also enforced by the model', function () {
        Supplier::factory()->regime(TaxRegime::PresumedProfit, true)->create();
    })->throws(InvalidArgumentException::class);
});

describe('read, update and delete', function () {
    it('lists only suppliers of the user tenant, ordered by name, with contract counts', function () {
        $b = Supplier::factory()->create(['legal_name' => 'Beta Serviços Ltda.']);
        Supplier::factory()->create(['legal_name' => 'Alfa Obras Ltda.']);
        Contract::factory()->for($b)->count(2)->create();
        app(TenantContext::class)->runAs($this->otherTenant, fn () => Supplier::factory()->create(['legal_name' => 'Aaa Outro Tenant']));

        $this->getJson('/api/suppliers')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.legal_name', 'Alfa Obras Ltda.')
            ->assertJsonPath('data.1.legal_name', 'Beta Serviços Ltda.')
            ->assertJsonPath('data.1.contracts_count', 2)
            ->assertJsonPath('meta.total', 2);
    });

    it('searches by name or CNPJ', function () {
        Supplier::factory()->create(['legal_name' => 'Vigilância Forte Ltda.', 'cnpj' => '11222333000181']);
        Supplier::factory()->create(['legal_name' => 'Papelaria Central Ltda.']);

        $this->getJson('/api/suppliers?search=vigil')->assertJsonCount(1, 'data');
        $this->getJson('/api/suppliers?search=11.222.333')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.legal_name', 'Vigilância Forte Ltda.');
    });

    it('caps the page size', function () {
        $this->getJson('/api/suppliers?per_page=500')->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
    });

    it('shows a supplier', function () {
        $supplier = Supplier::factory()->create();

        $this->getJson("/api/suppliers/{$supplier->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $supplier->id)
            ->assertJsonPath('data.contracts_count', 0);
    });

    it('updates a supplier partially', function () {
        $supplier = Supplier::factory()->create(['legal_name' => 'Nome Antigo Ltda.']);

        $this->patchJson("/api/suppliers/{$supplier->id}", ['legal_name' => 'Nome Novo Ltda.'])
            ->assertOk()
            ->assertJsonPath('data.legal_name', 'Nome Novo Ltda.');
    });

    it('keeps its own CNPJ on update without tripping the unique rule', function () {
        $supplier = Supplier::factory()->create(['cnpj' => '11222333000181']);

        $this->patchJson("/api/suppliers/{$supplier->id}", ['cnpj' => '11.222.333/0001-81'])->assertOk();
    });

    it('deletes a supplier without contracts', function () {
        $supplier = Supplier::factory()->create();

        $this->deleteJson("/api/suppliers/{$supplier->id}")->assertNoContent();

        expect(Supplier::count())->toBe(0);
    });

    it('refuses to delete a supplier with contracts', function () {
        $contract = Contract::factory()->create();

        $this->deleteJson("/api/suppliers/{$contract->supplier_id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Fornecedor possui contratos cadastrados e não pode ser excluído.');
    });
});

describe('tenant isolation', function () {
    beforeEach(function () {
        $this->foreign = app(TenantContext::class)->runAs($this->otherTenant, fn () => Supplier::factory()->create());
    });

    it('returns 404 for another tenant supplier on every verb', function (string $method) {
        $this->json($method, "/api/suppliers/{$this->foreign->id}", ['legal_name' => 'Invasão'])
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso não encontrado.');

        $stored = Supplier::withoutGlobalScope(TenantScope::class)->find($this->foreign->id);
        expect($stored)->not->toBeNull()->and($stored->legal_name)->not->toBe('Invasão');
    })->with(['GET', 'PATCH', 'PUT', 'DELETE']);

    it('ignores a tenant_id sent in the payload', function () {
        $this->postJson('/api/suppliers', validSupplierPayload(['tenant_id' => $this->otherTenant->id]))
            ->assertCreated();

        expect(Supplier::sole()->tenant_id)->toBe($this->user->tenant_id);
    });
});

it('requires authentication', function () {
    app('auth')->forgetGuards();

    $this->getJson('/api/suppliers')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Não autenticado.');
});
