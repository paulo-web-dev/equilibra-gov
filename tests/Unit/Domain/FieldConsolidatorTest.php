<?php

use App\Domain\Extraction\Data\ExtractedValue;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Domain\Extraction\FieldCatalog;
use App\Domain\Extraction\FieldConsolidator;
use App\Enums\Confidence;
use App\Enums\DocumentType;

/** @param array<string, array{0: string, 1?: Confidence}> $values */
function answer(array $values): ExtractionResult
{
    $all = [];

    foreach (FieldCatalog::keys() as $key) {
        $all[$key] = isset($values[$key])
            ? new ExtractedValue($key, $values[$key][0], $values[$key][1] ?? Confidence::High, "trecho {$key}", 1, null, $values[$key][0])
            : ExtractedValue::missing($key, 'não consta');
    }

    return new ExtractionResult($all, 'claude-sonnet-5-5');
}

it('takes each field from the document best suited to it', function () {
    $result = FieldConsolidator::consolidate([
        ['type' => DocumentType::Contract, 'result' => answer(['number' => ['015/2024'], 'total_value' => ['1000000.00'], 'ends_on' => ['2025-06-30'], 'iss_rate' => ['3.0000'], 'proposal_date' => ['2024-06-01']])],
        ['type' => DocumentType::Bdi, 'result' => answer(['iss_rate' => ['5.0000'], 'pis_rate' => ['1.6500'], 'number' => ['999/2099']])],
        ['type' => DocumentType::Amendment, 'result' => answer(['total_value' => ['1100000.00'], 'ends_on' => ['2026-06-30'], 'number' => ['015/2024']])],
        ['type' => DocumentType::Proposal, 'result' => answer(['proposal_date' => ['2024-06-10']])],
    ]);

    expect($result['number'])->toMatchArray(['document' => 0])        // contract
        ->and($result['iss_rate']['value']->value)->toBe('5.0000')    // BDI
        ->and($result['iss_rate']['document'])->toBe(1)
        ->and($result['pis_rate']['document'])->toBe(1)
        ->and($result['total_value']['value']->value)->toBe('1100000.00') // amendment
        ->and($result['ends_on']['document'])->toBe(2)
        ->and($result['proposal_date']['value']->value)->toBe('2024-06-10') // proposal
        ->and($result['object']['value']->found())->toBeFalse()
        ->and($result['object']['document'])->toBeNull();
});

it('a found value beats a missing one, whatever the document', function () {
    $result = FieldConsolidator::consolidate([
        ['type' => DocumentType::Bdi, 'result' => answer(['number' => ['015/2024']])],
        ['type' => DocumentType::Contract, 'result' => answer([])],
    ]);

    expect($result['number']['document'])->toBe(0);
});

it('breaks ties by confidence, then by the later document', function () {
    $byConfidence = FieldConsolidator::consolidate([
        ['type' => DocumentType::Contract, 'result' => answer(['number' => ['015/2024', Confidence::High]])],
        ['type' => DocumentType::Contract, 'result' => answer(['number' => ['15/2024', Confidence::Low]])],
    ]);
    $byOrder = FieldConsolidator::consolidate([
        ['type' => DocumentType::Amendment, 'result' => answer(['ends_on' => ['2025-06-30']])],
        ['type' => DocumentType::Amendment, 'result' => answer(['ends_on' => ['2026-06-30']])],
    ]);

    expect($byConfidence['number']['value']->value)->toBe('015/2024')
        ->and($byOrder['ends_on']['value']->value)->toBe('2026-06-30');
});

it('ranks an unidentified document last', function () {
    expect(FieldConsolidator::rank('number', null))->toBeGreaterThan(FieldConsolidator::rank('number', DocumentType::Bdi))
        ->and(FieldConsolidator::rank('iss_rate', DocumentType::Bdi))->toBe(0)
        ->and(FieldConsolidator::rank('total_value', DocumentType::Amendment))->toBe(0);
});
