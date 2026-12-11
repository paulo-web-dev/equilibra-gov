<?php

use Illuminate\Support\Facades\Schema;

/*
| Every business table must carry tenant_id. New tables that are genuinely
| global must be added here on purpose — in code review, not by accident.
*/
const TABLES_WITHOUT_TENANT = [
    // Laravel / framework infrastructure
    'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
    'sessions', 'password_reset_tokens', 'personal_access_tokens',
    // Tenancy root
    'tenants',
    // Global normative reference data, shared by all tenants
    'parametros_tributarios',
    // Per-municipality ISS rules (IBGE code): the same for every tenant of the municipality
    'parametros_municipais',
    'municipalities',     // IBGE list of municipalities (global reference)
    'parameter_revisions', // history of the two global parameter tables above
];

it('requires tenant_id on every business table', function () {
    $tables = collect(Schema::getTableListing(schemaQualified: false))
        ->reject(fn (string $table) => in_array($table, TABLES_WITHOUT_TENANT, true))
        ->reject(fn (string $table) => str_starts_with($table, 'sqlite_'));

    expect($tables)->not->toBeEmpty(); // at least "users"

    $tables->each(fn (string $table) => expect(Schema::hasColumn($table, 'tenant_id'))
        ->toBeTrue("A tabela [{$table}] não tem tenant_id. Dado de negócio precisa de tenant_id + BelongsToTenant."));
});
