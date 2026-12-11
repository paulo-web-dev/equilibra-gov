<?php

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\DraftChecks;
use App\Domain\Extraction\FieldCatalog;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExtractedFieldResource;
use App\Models\Contract;
use App\Services\Contracts\ContractEnricher;
use App\Services\Contracts\ContractReview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Review of the fields extracted for a contract draft.
 */
class ContractFieldController extends Controller
{
    public function index(Contract $contract): AnonymousResourceCollection
    {
        $order = array_flip(FieldCatalog::keys());

        $fields = $contract->extractedFields()->with(['reviewer', 'revisions'])->get()
            ->sortBy(fn ($f) => $order[$f->field] ?? PHP_INT_MAX)
            ->values();

        return ExtractedFieldResource::collection($fields)->additional(['meta' => [
            'alerts' => [
                ...ContractEnricher::alerts($contract->enrichment),
                ...array_map(fn ($alert) => $alert->toArray(), DraftChecks::alerts(
                    $fields->pluck('value', 'field')->all(),
                    $fields->mapWithKeys(fn ($f) => [$f->field => $f->ai_reason ?? $f->ai_excerpt])->all(),
                )),
            ],
            'enrichment' => $contract->enrichment,
        ]]);
    }

    /**
     * {"value": ...} replaces the value (null = "não consta no contrato");
     * {"confirm": true} accepts the current value as it is.
     */
    public function update(Request $request, Contract $contract, string $field, ContractReview $review): ExtractedFieldResource
    {
        $extracted = $contract->extractedFields()->where('field', $field)->firstOrFail();

        $changeValue = $request->exists('value');

        $request->validate([
            'value' => ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_null($value) && ! is_scalar($value)) {
                    $fail('O valor deve ser texto, número, booleano ou nulo.');
                }
            }],
            'confirm' => $changeValue ? ['prohibited'] : ['required', 'accepted'],
        ], [
            'confirm.required' => 'Envie "value" para corrigir o campo ou "confirm": true para confirmar o valor atual.',
            'confirm.prohibited' => 'Envie "value" ou "confirm", não os dois.',
        ]);

        $value = $request->input('value');
        $value = is_bool($value) ? ($value ? 'true' : 'false') : ($value === null ? null : (string) $value);

        $extracted = $review->reviewField($extracted, $request->user(), $changeValue, $value);

        return ExtractedFieldResource::make($extracted->load(['reviewer', 'revisions']));
    }
}
