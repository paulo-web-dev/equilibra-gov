<?php

use App\Enums\AuditAction;
use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use App\Enums\ContractCategory;
use App\Enums\ContractStatus;
use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Enums\FieldSource;
use App\Enums\PublicBodySubtype;
use App\Enums\RebalancingDirection;
use App\Enums\SubscriptionPlan;
use App\Enums\TaxRegime;
use App\Enums\TriageCategory;
use App\Enums\UserRole;

/*
| Migrations run on SQLite (dev, tests) and on MySQL 8 / PostgreSQL 15
| (production). SQLite accepts things the others refuse: guard them here.
*/

it('never uses SET NULL on a composite foreign key with tenant_id (NOT NULL)', function () {
    $offenders = [];

    foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') as $file) {
        $code = file_get_contents($file);

        if (preg_match_all("/foreign\\(\\['tenant_id',[^;]*?;/s", $code, $matches)) {
            foreach ($matches[0] as $statement) {
                if (str_contains($statement, 'nullOnDelete') || str_contains($statement, "onDelete('set null')")) {
                    $offenders[] = basename($file);
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('fits every value of the enums stored in length-limited columns (MySQL truncates, SQLite does not)', function (string $enum, int $length) {
    $longest = max(array_map(fn ($case) => mb_strlen((string) $case->value), $enum::cases()));

    expect($longest)->toBeLessThanOrEqual($length);
})->with([
    'extracted_fields.source' => [FieldSource::class, 20],
    'contract_documents.type' => [DocumentType::class, 30],
    'contract_documents.triage_category' => [TriageCategory::class, 30],
    'contract_documents.extraction_status' => [ExtractionStatus::class, 20],
    'contracts.category' => [ContractCategory::class, 40],
    'contracts.status' => [ContractStatus::class, 20],
    'tenants.subtype' => [PublicBodySubtype::class, 30],
    'tenants.plan' => [SubscriptionPlan::class, 30],
    'audit_logs.action' => [AuditAction::class, 40],
    'analyses.direction' => [RebalancingDirection::class, 30],
    'contractor_claims.kind' => [ClaimKind::class, 30],
    'contractor_claims.status' => [ClaimStatus::class, 20],
    'users.role' => [UserRole::class, 20],
    'suppliers.tax_regime' => [TaxRegime::class, 30],
]);
