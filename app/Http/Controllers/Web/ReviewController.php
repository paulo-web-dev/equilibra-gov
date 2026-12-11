<?php

namespace App\Http\Controllers\Web;

use App\Domain\Extraction\Data\FieldType;
use App\Domain\Extraction\DraftChecks;
use App\Domain\Extraction\FieldCatalog;
use App\Enums\Confidence;
use App\Enums\ExtractionStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ExtractedField;
use App\Services\Contracts\ContractEnricher;
use App\Services\Contracts\ContractReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Review of a draft, field by field, with the AI evidence and the origin of each value. */
class ReviewController extends Controller
{
    public function edit(Contract $contract): View|RedirectResponse
    {
        if (! $contract->isDraft()) {
            return redirect()->route('contracts.show', $contract);
        }

        $order = array_flip(FieldCatalog::keys());
        $fields = $contract->extractedFields()->with(['reviewer', 'revisions.user', 'document'])->get()
            ->sortBy(fn (ExtractedField $f) => $order[$f->field] ?? PHP_INT_MAX)
            ->values();

        $alerts = [
            ...ContractEnricher::alerts($contract->enrichment),
            ...array_map(fn ($alert) => $alert->toArray(), DraftChecks::alerts(
                $fields->pluck('value', 'field')->all(),
                $fields->mapWithKeys(fn ($f) => [$f->field => $f->ai_reason ?? $f->ai_excerpt])->all(),
            )),
        ];

        $documents = $contract->documents()->orderBy('id')->get();

        return view('web.contracts.review', [
            'contract' => $contract,
            'fields' => $fields,
            'alerts' => $alerts,
            'documents' => $documents,
            'pending' => $fields->reject(fn (ExtractedField $f) => $f->isReviewed())->count(),
            'highPending' => $fields->filter(fn (ExtractedField $f) => ! $f->isReviewed() && $f->confidence === Confidence::High)->count(),
            'extracting' => $documents->contains(fn ($d) => in_array($d->extraction_status, [ExtractionStatus::Pending, ExtractionStatus::Processing, ExtractionStatus::Batched], true)),
        ]);
    }

    /** "confirm" accepts the current value; otherwise "value" replaces it ("absent" = not in the contract). */
    public function updateField(Request $request, Contract $contract, string $field, ContractReview $review): RedirectResponse
    {
        $extracted = $contract->extractedFields()->where('field', $field)->firstOrFail();
        $request->validate(['value' => ['nullable', 'string', 'max:5000']]);

        if ($request->input('action') === 'confirm') {
            $review->reviewField($extracted, $request->user(), false);
        } else {
            $value = $request->boolean('absent') ? null : $request->input('value');
            $value = $value === null || trim($value) === '' ? null : trim($value);

            if ($value === null && ! $request->boolean('absent') && $extracted->definition()->type !== FieldType::Boolean) {
                return back()->withErrors(["field.{$field}" => 'Informe o valor ou marque "não consta".'])->withInput()->withFragment("campo-{$field}");
            }

            try {
                $review->reviewField($extracted, $request->user(), true, $value);
            } catch (BusinessRuleViolation $e) {
                return back()->withErrors(["field.{$field}" => $e->getMessage()])->withInput()->withFragment("campo-{$field}");
            }
        }

        return redirect()->to(route('contracts.review', $contract).'#campo-'.$field)
            ->with('status', 'Campo "'.$extracted->definition()->label.'" conferido.');
    }

    /** Accepts, as they are, the unreviewed fields with high confidence. */
    public function confirmHighConfidence(Request $request, Contract $contract, ContractReview $review): RedirectResponse
    {
        $fields = $contract->extractedFields()->whereNull('reviewed_at')->where('confidence', Confidence::High->value)->get();

        foreach ($fields as $field) {
            $review->reviewField($field->setRelation('contract', $contract), $request->user(), false);
        }

        return back()->with('status', $fields->count().' campo(s) de confiança alta confirmado(s).');
    }

    public function enrich(Request $request, Contract $contract, ContractEnricher $enricher): RedirectResponse
    {
        if (! $contract->isDraft()) {
            return back()->with('error', 'O enriquecimento automático só roda em contratos em rascunho.');
        }

        $enricher->enrich($contract, fresh: $request->boolean('fresh'));

        return back()->with('status', 'Consulta à Receita Federal e ao IBGE refeita.');
    }

    public function confirm(Request $request, Contract $contract, ContractReview $review): RedirectResponse
    {
        try {
            $review->confirm($contract, $request->user());
        } catch (BusinessRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        // The contract page opens on the verdict card.
        return redirect()->to(route('contracts.show', $contract).'#veredito')
            ->with('status', 'Contrato conferido. A análise foi gerada com os parâmetros vigentes.')
            ->with('just_analyzed', true);
    }
}
