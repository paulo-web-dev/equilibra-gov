<?php

namespace App\Domain\Extraction;

use App\Domain\Extraction\Data\ExtractedValue;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Enums\Confidence;
use App\Enums\DocumentType;

/**
 * Consolidates the AI answers of several documents of the same contract into
 * one value per field, keeping which document supports it.
 *
 * For each field, the document best suited to it wins: the amendment for
 * values and end date, the BDI and the cost sheet for rates and shares, the
 * proposal for the proposal date, the contract for everything else. Ties go
 * to the higher confidence, then to the later document. A found value always
 * beats a missing one. The same rule decides, in the API flow, whether a new
 * document replaces the AI answer already on the draft.
 */
final class FieldConsolidator
{
    private const AMENDABLE = ['total_value', 'monthly_value', 'balance_value', 'balance_reference_date', 'ends_on'];

    private const COSTS = [
        'iss_rate', 'bdi_rate', 'pis_rate', 'cofins_rate', 'pis_cofins_rate', 'cprb_rate', 'irpj_csll_rate',
        'profit_rate', 'overhead_rate', 'materials_share', 'labor_share', 'has_employee', 'cct_weekly_hours',
        'cct_monthly_divisor', 'contractor_tax_regime',
    ];

    /** Best first. */
    private const ORDER = [
        'identity' => [DocumentType::Contract, DocumentType::Summary, DocumentType::Amendment, DocumentType::Proposal, DocumentType::Notice, DocumentType::CostSheet, DocumentType::Bdi],
        'amendable' => [DocumentType::Amendment, DocumentType::Contract, DocumentType::Summary, DocumentType::Proposal, DocumentType::Notice, DocumentType::CostSheet, DocumentType::Bdi],
        'costs' => [DocumentType::Bdi, DocumentType::CostSheet, DocumentType::Proposal, DocumentType::Contract, DocumentType::Amendment, DocumentType::Notice, DocumentType::Summary],
        'proposal' => [DocumentType::Proposal, DocumentType::Contract, DocumentType::Notice, DocumentType::Summary, DocumentType::Amendment, DocumentType::CostSheet, DocumentType::Bdi],
    ];

    /** Lower is better; an unknown type ranks last. */
    public static function rank(string $field, ?DocumentType $type): int
    {
        $group = match (true) {
            in_array($field, self::AMENDABLE, true) => 'amendable',
            in_array($field, self::COSTS, true) => 'costs',
            $field === 'proposal_date' => 'proposal',
            default => 'identity',
        };

        $position = $type === null ? false : array_search($type, self::ORDER[$group], true);

        return $position === false ? count(self::ORDER[$group]) : $position;
    }

    /**
     * Whether a new answer (from a later document) replaces the current one.
     */
    public static function prefers(
        string $field,
        ExtractedValue $new,
        ?DocumentType $newType,
        bool $currentFound,
        ?DocumentType $currentType,
        ?Confidence $currentConfidence,
    ): bool {
        if (! $new->found()) {
            return false;
        }

        if (! $currentFound) {
            return true;
        }

        $byType = self::rank($field, $newType) <=> self::rank($field, $currentType);

        if ($byType !== 0) {
            return $byType < 0;
        }

        return self::weight($new->confidence) >= self::weight($currentConfidence); // tie: the later document
    }

    /**
     * @param  list<array{type: ?DocumentType, result: ExtractionResult, name?: string}>  $documents  in order (later = newer)
     * @return array<string, array{value: ExtractedValue, document: ?int}> document = index in $documents (null when no document has it)
     */
    public static function consolidate(array $documents): array
    {
        $read = array_map(fn ($d) => ['name' => $d['name'] ?? null, 'type' => $d['type']], $documents);
        $chosen = [];

        foreach (FieldCatalog::keys() as $key) {
            $best = null;

            foreach ($documents as $index => $document) {
                $value = $document['result']->get($key);

                if ($value === null) {
                    continue;
                }

                if ($best === null) {
                    $best = ['value' => $value, 'document' => $value->found() ? $index : null, 'type' => $document['type']];

                    continue;
                }

                if (self::prefers($key, $value, $document['type'], $best['value']->found(), $best['type'], $best['value']->confidence)) {
                    $best = ['value' => $value, 'document' => $index, 'type' => $document['type']];
                }
            }

            if ($best !== null && ! $best['value']->found() && count($documents) > 1) {
                // Missing everywhere: the reason lists every document read, not the first one's.
                $invalid = self::firstInvalid($documents, $key);
                $best['value'] = $invalid ?? ExtractedValue::missing($key, self::missingReason($read));
            }

            $chosen[$key] = ['value' => $best['value'] ?? ExtractedValue::missing($key, 'Nenhum documento trouxe este campo.'), 'document' => $best['document'] ?? null];
        }

        return $chosen;
    }

    /**
     * Reason of a field no document has.
     *
     * @param  list<array{name: ?string, type: ?DocumentType}>  $documents
     */
    public static function missingReason(array $documents): string
    {
        $names = array_map(
            fn ($d) => ($d['name'] === null ? 'documento' : "\"{$d['name']}\"").' ('.($d['type']?->label() ?? 'tipo não identificado').')',
            $documents,
        );

        return count($names) === 1
            ? "Não encontrado no documento lido: {$names[0]}."
            : 'Não encontrado em nenhum dos '.count($names).' documentos lidos: '.implode(', ', $names).'.';
    }

    /**
     * A value the AI read but could not normalize keeps its raw text: more
     * useful in the review than the list of documents.
     *
     * @param  list<array{type: ?DocumentType, result: ExtractionResult}>  $documents
     */
    private static function firstInvalid(array $documents, string $key): ?ExtractedValue
    {
        foreach ($documents as $document) {
            $value = $document['result']->get($key);

            if ($value !== null && ! $value->found() && $value->rawValue !== null) {
                return $value;
            }
        }

        return null;
    }

    private static function weight(?Confidence $confidence): int
    {
        return match ($confidence) {
            Confidence::High => 3,
            Confidence::Medium => 2,
            Confidence::Low => 1,
            null => 0,
        };
    }
}
