<?php

use App\Domain\Extraction\DraftChecks;
use App\Domain\Extraction\FieldCatalog;
use App\Enums\DocumentType;
use App\Enums\TriageCategory;

it('skips engineering projects, memorials, opinions, session notices, Equilibra.gov reports and non-procurement documents only', function () {
    $skipped = array_values(array_filter(TriageCategory::cases(), fn ($c) => $c->skip()));

    expect($skipped)->toBe([TriageCategory::EngineeringProject, TriageCategory::Memorial, TriageCategory::Opinion, TriageCategory::SessionNotice, TriageCategory::EquilibraReport, TriageCategory::NotProcurement])
        ->and(TriageCategory::Other->skip())->toBeFalse()
        ->and(TriageCategory::Bdi->documentType())->toBe(DocumentType::Bdi)
        ->and(TriageCategory::Memorial->documentType())->toBeNull();
});

it('covers every document type with a triage category', function () {
    foreach (DocumentType::cases() as $type) {
        expect(TriageCategory::from($type->value)->documentType())->toBe($type);
    }
});

it('reminds that art. 374, §2º, applies when the contract puts the taxes on the contractor', function () {
    $alerts = DraftChecks::alerts(
        ['tax_risk_assigned_to_contractor' => 'true'],
        ['tax_risk_assigned_to_contractor' => 'Itens 10.24 e 25.4 da minuta: tributos por conta da contratada.'],
    );

    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]->code)->toBe('tax_risk_on_contractor')
        ->and($alerts[0]->message)->toBe('O contrato atribui os tributos (ou o risco tributário) à contratada (Itens 10.24 e 25.4 da minuta: tributos por conta da contratada). Isso não afasta o reequilíbrio da reforma tributária: o art. 374, §2º, da LC 214/2025 garante-o mesmo assim.')
        ->and(DraftChecks::alerts(['tax_risk_assigned_to_contractor' => 'false']))->toBe([])
        ->and(DraftChecks::alerts(['tax_risk_assigned_to_contractor' => null]))->toBe([]);
});

it('tells the AI that a clause putting the taxes on the contractor is enough for true', function () {
    expect(FieldCatalog::get('tax_risk_assigned_to_contractor')->instructions)
        ->toContain('Essa cláusula basta para true')
        ->toContain('correrão por conta da contratada todos os tributos')
        ->toContain('minuta anexa ao edital');
});
