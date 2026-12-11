<?php

use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;

beforeEach(function () {
    $this->user = actingAsTenantUser();
    $this->supplier = Supplier::factory()->create(['legal_name' => 'Vigilância Forte Ltda.']);
    $this->otherTenant = Tenant::factory()->create();
});

function validContractPayload(int $supplierId, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $supplierId,
        'number' => '012/2026',
        'procurement_process' => 'PE 45/2025',
        'object' => 'Vigilância patrimonial armada, 24h, 4 postos',
        'category' => 'servico_dedicacao_exclusiva',
        'total_value' => '1500000.00',
        'monthly_value' => '125000.00',
        'signed_on' => '2026-01-15',
        'starts_on' => '2026-02-01',
        'ends_on' => '2027-01-31',
    ], $overrides);
}

describe('create', function () {
    it('creates a contract with money as strings and dates as Y-m-d', function () {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id))
            ->assertCreated()
            ->assertJsonPath('data.number', '012/2026')
            ->assertJsonPath('data.category', 'servico_dedicacao_exclusiva')
            ->assertJsonPath('data.category_label', 'Serviço contínuo com dedicação exclusiva de mão de obra')
            ->assertJsonPath('data.has_dedicated_labor', true)
            ->assertJsonPath('data.total_value', '1500000.00')
            ->assertJsonPath('data.monthly_value', '125000.00')
            ->assertJsonPath('data.starts_on', '2026-02-01')
            ->assertJsonPath('data.ends_on', '2027-01-31')
            ->assertJsonPath('data.supplier.legal_name', 'Vigilância Forte Ltda.');

        $contract = Contract::sole();

        expect($contract->tenant_id)->toBe($this->user->tenant_id)
            ->and($contract->getRawOriginal('starts_on'))->toBe('2026-02-01');
    });

    it('accepts money as JSON numbers and pads to two decimals', function (int|float $value, string $expected) {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['total_value' => $value]))
            ->assertCreated()
            ->assertJsonPath('data.total_value', $expected);
    })->with([
        [1500000, '1500000.00'],
        [1500.5, '1500.50'],
        [0.1, '0.10'],
    ]);

    it('rejects malformed money', function (mixed $value) {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['total_value' => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['total_value' => 'O campo valor global deve ser um valor não negativo com até duas casas decimais e ponto como separador (ex.: 1500000.00).']);
    })->with(['-10.00', '10.001', '1.500.000,00', '1e6', 'abc', '12345678901234.00']);

    it('allows an open-ended validity and no monthly value', function () {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['ends_on' => null, 'monthly_value' => null, 'category' => 'compra']))
            ->assertCreated()
            ->assertJsonPath('data.ends_on', null)
            ->assertJsonPath('data.monthly_value', null)
            ->assertJsonPath('data.has_dedicated_labor', false);
    });

    it('validates required fields with Portuguese messages', function () {
        $this->postJson('/api/contracts', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'supplier_id' => 'O campo fornecedor é obrigatório.',
                'number' => 'O campo número do contrato é obrigatório.',
                'object' => 'O campo objeto é obrigatório.',
                'category' => 'O campo categoria é obrigatório.',
                'total_value' => 'O campo valor global é obrigatório.',
                'starts_on' => 'O campo início da vigência é obrigatório.',
            ]);
    });

    it('rejects dates outside Y-m-d', function () {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['starts_on' => '01/02/2026']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['starts_on' => 'O campo início da vigência deve estar no formato Y-m-d.']);
    });

    it('rejects an end date before the start date', function () {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['ends_on' => '2026-01-31']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ends_on' => 'O fim da vigência deve ser igual ou posterior ao início.']);
    });

    it('accepts a single-day validity', function () {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['ends_on' => '2026-02-01']))
            ->assertCreated();
    });

    it('rejects a duplicated number within the tenant but allows it in another tenant', function () {
        Contract::factory()->for($this->supplier)->create(['number' => '012/2026']);

        $this->postJson('/api/contracts', validContractPayload($this->supplier->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['number' => 'Já existe um contrato com este número.']);

        Contract::query()->delete();
        app(TenantContext::class)->runAs($this->otherTenant, fn () => Contract::factory()->create(['number' => '012/2026']));

        $this->postJson('/api/contracts', validContractPayload($this->supplier->id))->assertCreated();
    });

    it('rejects an unknown category', function () {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['category' => 'consultoria']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);
    });
});

describe('update and delete', function () {
    beforeEach(function () {
        $this->contract = Contract::factory()->for($this->supplier)->create([
            'starts_on' => '2026-03-01',
            'ends_on' => '2027-02-28',
        ]);
    });

    it('updates a contract partially', function () {
        $this->patchJson("/api/contracts/{$this->contract->id}", ['total_value' => '130000.5'])
            ->assertOk()
            ->assertJsonPath('data.total_value', '130000.50')
            ->assertJsonPath('data.number', $this->contract->number);
    });

    it('checks validity order against stored dates on partial updates', function (array $payload) {
        $this->patchJson("/api/contracts/{$this->contract->id}", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ends_on' => 'O fim da vigência deve ser igual ou posterior ao início.']);
    })->with([
        'only end before stored start' => [['ends_on' => '2026-02-28']],
        'only start after stored end' => [['starts_on' => '2027-03-01']],
    ]);

    it('lets an update clear the end date', function () {
        $this->patchJson("/api/contracts/{$this->contract->id}", ['ends_on' => null])
            ->assertOk()
            ->assertJsonPath('data.ends_on', null);
    });

    it('keeps its own number on update without tripping the unique rule', function () {
        $this->patchJson("/api/contracts/{$this->contract->id}", ['number' => $this->contract->number])->assertOk();
    });

    it('moves the contract to another supplier of the same tenant', function () {
        $other = Supplier::factory()->create();

        $this->patchJson("/api/contracts/{$this->contract->id}", ['supplier_id' => $other->id])
            ->assertOk()
            ->assertJsonPath('data.supplier_id', $other->id);
    });

    it('deletes a contract', function () {
        $this->deleteJson("/api/contracts/{$this->contract->id}")->assertNoContent();

        expect(Contract::count())->toBe(0);
    });
});

describe('listing', function () {
    beforeEach(function () {
        $other = Supplier::factory()->create();

        Contract::factory()->for($this->supplier)->dedicatedLabor()->create([
            'number' => '001/2025', 'object' => 'Limpeza predial', 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31',
        ]);
        Contract::factory()->for($this->supplier)->dedicatedLabor()->create([
            'number' => '002/2026', 'object' => 'Vigilância armada', 'starts_on' => '2026-01-01', 'ends_on' => null,
        ]);
        Contract::factory()->for($other)->create([
            'number' => '003/2026', 'object' => 'Material de escritório', 'category' => 'compra', 'starts_on' => '2026-06-01', 'ends_on' => '2026-12-31',
        ]);

        app(TenantContext::class)->runAs($this->otherTenant, fn () => Contract::factory()->create(['number' => '999/2026']));
    });

    it('lists only contracts of the user tenant, newest first, with suppliers', function () {
        $this->getJson('/api/contracts')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.number', '003/2026')
            ->assertJsonPath('data.2.number', '001/2025')
            ->assertJsonPath('data.2.supplier.legal_name', 'Vigilância Forte Ltda.');
    });

    it('filters by supplier, category, search and validity', function (string $query, array $numbers) {
        $query = str_replace('{supplier}', (string) $this->supplier->id, $query);

        $response = $this->getJson("/api/contracts?{$query}")->assertOk();

        expect(collect($response->json('data'))->pluck('number')->all())->toEqualCanonicalizing($numbers);
    })->with([
        'supplier' => ['supplier_id={supplier}', ['001/2025', '002/2026']],
        'category' => ['category=compra', ['003/2026']],
        'search by object' => ['search=vigil', ['002/2026']],
        'search by number' => ['search=001', ['001/2025']],
        'active mid-2025' => ['active_on=2025-06-30', ['001/2025']],
        'active on last day' => ['active_on=2025-12-31', ['001/2025']],
        'active day after end' => ['active_on=2026-01-01', ['002/2026']],
        'active open-ended' => ['active_on=2030-01-01', ['002/2026']],
        'active overlap' => ['active_on=2026-07-01', ['002/2026', '003/2026']],
    ]);

    it('rejects invalid filters', function () {
        $this->getJson('/api/contracts?category=nada&active_on=31/12/2026')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category', 'active_on']);
    });
});

describe('tenant isolation', function () {
    beforeEach(function () {
        $this->foreignContract = app(TenantContext::class)->runAs($this->otherTenant, fn () => Contract::factory()->create());
    });

    it('returns 404 for another tenant contract on every verb', function (string $method) {
        $this->json($method, "/api/contracts/{$this->foreignContract->id}", ['object' => 'Invasão'])
            ->assertNotFound();

        $stored = Contract::withoutGlobalScope(TenantScope::class)->find($this->foreignContract->id);
        expect($stored)->not->toBeNull()->and($stored->object)->not->toBe('Invasão');
    })->with(['GET', 'PATCH', 'DELETE']);

    it('rejects a supplier of another tenant on create and update', function () {
        $foreignSupplierId = $this->foreignContract->supplier_id;

        $this->postJson('/api/contracts', validContractPayload($foreignSupplierId))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id' => 'Fornecedor não encontrado.']);

        $own = Contract::factory()->for($this->supplier)->create();

        $this->patchJson("/api/contracts/{$own->id}", ['supplier_id' => $foreignSupplierId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id']);
    });

    it('does not filter into another tenant through supplier_id', function () {
        $this->getJson("/api/contracts?supplier_id={$this->foreignContract->supplier_id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    });
});

describe('balance reference date', function () {
    it('asks for the date the balance refers to', function () {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['balance_value' => '400000.00']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.balance_reference_date.0', 'Informe a data de referência do saldo a executar (a data a que o saldo se refere).');

        $id = $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['balance_value' => '400000.00', 'balance_reference_date' => '2026-11-30']))
            ->assertCreated()
            ->assertJsonPath('data.balance_reference_date', '2026-11-30')
            ->json('data.id');

        // Partial update: the stored date still counts; clearing it while a balance exists does not.
        $this->patchJson("/api/contracts/{$id}", ['balance_value' => '350000.00'])->assertOk();
        $this->patchJson("/api/contracts/{$id}", ['balance_reference_date' => null])->assertUnprocessable();
        $this->patchJson("/api/contracts/{$id}", ['balance_value' => null, 'balance_reference_date' => null])->assertOk();
    });

    it('rejects a date in another format', function () {
        $this->postJson('/api/contracts', validContractPayload($this->supplier->id, ['balance_value' => '1.00', 'balance_reference_date' => '30/11/2026']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.balance_reference_date.0', fn ($m) => str_contains($m, 'data de referência do saldo'));
    });
});

it('records whether the contractor has an employee in the execution (yes / no / not informed)', function () {
    $id = $this->postJson('/api/contracts', validContractPayload($this->supplier->id))
        ->assertCreated()
        ->assertJsonPath('data.has_employee', null)
        ->assertJsonPath('data.has_employee_label', 'Não informado')
        ->json('data.id');

    $this->patchJson("/api/contracts/{$id}", ['has_employee' => true])->assertOk()
        ->assertJsonPath('data.has_employee', true)->assertJsonPath('data.has_employee_label', 'Sim');
    $this->patchJson("/api/contracts/{$id}", ['has_employee' => false])->assertOk()
        ->assertJsonPath('data.has_employee_label', 'Não');
    $this->patchJson("/api/contracts/{$id}", ['has_employee' => 'talvez'])->assertUnprocessable()
        ->assertJsonValidationErrors(['has_employee' => 'possui empregado na execução']);
});
