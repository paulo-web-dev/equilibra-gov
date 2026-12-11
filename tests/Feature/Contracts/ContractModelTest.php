<?php

use App\Enums\ContractCategory;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($this->tenant);
});

it('cannot point to a supplier of another tenant, even bypassing validation', function () {
    $foreignSupplier = app(TenantContext::class)->runAs(Tenant::factory()->create(), fn () => Supplier::factory()->create());

    Contract::factory()->create(['supplier_id' => $foreignSupplier->id]);
})->throws(QueryException::class);

it('refuses negative values and inverted validity at the model level', function (array $attributes) {
    Contract::factory()->create($attributes);
})->throws(InvalidArgumentException::class)->with([
    'negative total' => [['total_value' => '-0.01']],
    'negative monthly' => [['monthly_value' => '-1.00']],
    'end before start' => [['starts_on' => '2026-03-01', 'ends_on' => '2026-02-28']],
]);

it('knows whether it is active on a date, including the edges', function () {
    $contract = Contract::factory()->make(['starts_on' => '2026-03-01', 'ends_on' => '2027-02-28']);

    expect($contract->isActiveOn('2026-02-28'))->toBeFalse()
        ->and($contract->isActiveOn('2026-03-01'))->toBeTrue()
        ->and($contract->isActiveOn('2027-02-28'))->toBeTrue()
        ->and($contract->isActiveOn('2027-03-01'))->toBeFalse();

    $openEnded = Contract::factory()->make(['starts_on' => '2026-03-01', 'ends_on' => null]);

    expect($openEnded->isActiveOn('2040-01-01'))->toBeTrue();
});

it('flags dedicated labor only for dedicated labor services', function (ContractCategory $category) {
    $contract = Contract::factory()->make(['category' => $category]);

    expect($contract->hasDedicatedLabor())->toBe($category === ContractCategory::DedicatedLaborService);
})->with(ContractCategory::cases());

it('creates the factory supplier in the tenant given explicitly when there is no context', function () {
    app(TenantContext::class)->forget();

    $contract = Contract::factory()->create(['tenant_id' => $this->tenant->id]);

    app(TenantContext::class)->set($this->tenant);

    expect($contract->tenant_id)->toBe($this->tenant->id)
        ->and($contract->supplier()->sole()->tenant_id)->toBe($this->tenant->id);
});
