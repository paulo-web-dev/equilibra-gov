<?php

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Exceptions\CrossTenantViolationException;
use App\Tenancy\Exceptions\TenantNotResolvedException;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\ProbeRecord;

beforeEach(function () {
    ProbeRecord::createTable();

    $this->tenantA = Tenant::factory()->create(['legal_name' => 'Prefeitura A']);
    $this->tenantB = Tenant::factory()->create(['legal_name' => 'Prefeitura B']);

    $this->context = app(TenantContext::class);

    $this->context->runAs($this->tenantA, function () {
        ProbeRecord::create(['title' => 'Contrato A1']);
        ProbeRecord::create(['title' => 'Contrato A2']);
    });

    $this->recordB = $this->context->runAs($this->tenantB, fn () => ProbeRecord::create(['title' => 'Contrato B1']));
});

describe('model layer', function () {
    it('only returns records of the current tenant', function () {
        $this->context->set($this->tenantA);

        expect(ProbeRecord::count())->toBe(2)
            ->and(ProbeRecord::pluck('title')->all())->toEqualCanonicalizing(['Contrato A1', 'Contrato A2'])
            ->and(ProbeRecord::find($this->recordB->id))->toBeNull();

        $this->context->set($this->tenantB);

        expect(ProbeRecord::pluck('title')->all())->toBe(['Contrato B1']);
    });

    it('fills tenant_id from the context on create', function () {
        $record = $this->context->runAs($this->tenantB, fn () => ProbeRecord::create(['title' => 'Novo']));

        expect($record->tenant_id)->toBe($this->tenantB->id);
    });

    it('fails closed when there is no tenant in the context', function () {
        $this->context->forget();

        ProbeRecord::count();
    })->throws(TenantNotResolvedException::class);

    it('refuses to create without tenant when there is no context', function () {
        $this->context->forget();

        ProbeRecord::create(['title' => 'Órfão']);
    })->throws(TenantNotResolvedException::class);

    it('refuses to create a record for another tenant', function () {
        $this->context->set($this->tenantA);

        ProbeRecord::create(['title' => 'Intruso', 'tenant_id' => $this->tenantB->id]);
    })->throws(CrossTenantViolationException::class);

    it('refuses to move a record to another tenant', function () {
        $this->context->set($this->tenantB);

        $this->recordB->forceFill(['tenant_id' => $this->tenantA->id])->save();
    })->throws(CrossTenantViolationException::class);

    it('scopes mass updates and deletes to the current tenant', function () {
        $this->context->set($this->tenantA);

        ProbeRecord::query()->update(['title' => 'Alterado']);
        ProbeRecord::query()->delete();

        $all = ProbeRecord::withoutGlobalScope(TenantScope::class)->get();

        expect($all)->toHaveCount(1)
            ->and($all->first()->title)->toBe('Contrato B1');
    });

    it('restores the previous tenant after runAs', function () {
        $this->context->set($this->tenantA);

        $this->context->runAs($this->tenantB, fn () => null);

        expect($this->context->id())->toBe($this->tenantA->id);
    });

    it('allows an explicit, grep-able bypass for platform tasks', function () {
        $this->context->forget();

        expect(ProbeRecord::withoutGlobalScope(TenantScope::class)->count())->toBe(3);
    });
});

describe('HTTP layer', function () {
    beforeEach(function () {
        Route::middleware(['api', 'auth:sanctum', 'tenant'])->prefix('api')->group(function () {
            Route::get('/_probe', fn () => ProbeRecord::orderBy('title')->pluck('title'));
            Route::get('/_probe/{record}', fn (ProbeRecord $record) => $record->only('id', 'title'));
        });

        $this->userA = User::factory()->for($this->tenantA)->create();
        $this->userB = User::factory()->for($this->tenantB)->create();
    });

    it('lists only the data of the authenticated user tenant', function () {
        Sanctum::actingAs($this->userA);
        $this->getJson('/api/_probe')->assertOk()->assertExactJson(['Contrato A1', 'Contrato A2']);

        Sanctum::actingAs($this->userB);
        $this->getJson('/api/_probe')->assertOk()->assertExactJson(['Contrato B1']);
    });

    it('returns 404 when fetching another tenant record by id', function () {
        Sanctum::actingAs($this->userA);

        $this->getJson("/api/_probe/{$this->recordB->id}")->assertNotFound();
    });

    it('returns the record when it belongs to the user tenant', function () {
        Sanctum::actingAs($this->userB);

        $this->getJson("/api/_probe/{$this->recordB->id}")
            ->assertOk()
            ->assertJson(['title' => 'Contrato B1']);
    });

    it('rejects unauthenticated requests', function () {
        $this->getJson('/api/_probe')->assertUnauthorized();
    });
});
