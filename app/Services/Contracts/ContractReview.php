<?php

namespace App\Services\Contracts;

use App\Domain\Extraction\Exceptions\InvalidFieldValue;
use App\Domain\Extraction\FieldCatalog;
use App\Domain\Extraction\FieldNormalizer;
use App\Enums\ContractStatus;
use App\Enums\FieldSource;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\ExtractedField;
use App\Models\ExtractedFieldRevision;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\PlanUsage;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Human review of a contract draft: confirm or correct each field (with an
 * audit trail), then mark the contract as reviewed — which writes the values
 * into the contract, links (or creates) the supplier and runs the engine.
 */
final class ContractReview
{
    /** Without these the contract cannot exist as a reviewed record. */
    private const REQUIRED = ['number', 'object', 'category', 'contractor_name', 'contractor_cnpj', 'total_value', 'starts_on'];

    /** Field key => contract column, for fields stored on the contract itself. */
    private const CONTRACT_COLUMNS = [
        'number' => 'number', 'object' => 'object', 'category' => 'category',
        'contracting_party_name' => 'contracting_party_name', 'contracting_party_cnpj' => 'contracting_party_cnpj',
        'total_value' => 'total_value', 'monthly_value' => 'monthly_value', 'balance_value' => 'balance_value', 'balance_reference_date' => 'balance_reference_date',
        'signed_on' => 'signed_on', 'starts_on' => 'starts_on', 'ends_on' => 'ends_on',
        'proposal_date' => 'proposal_date', 'city' => 'city', 'state' => 'state', 'ibge_city_code' => 'ibge_city_code',
        'iss_rate' => 'iss_rate', 'bdi_rate' => 'bdi_rate', 'pis_rate' => 'pis_rate', 'cofins_rate' => 'cofins_rate', 'pis_cofins_rate' => 'pis_cofins_rate', 'cprb_rate' => 'cprb_rate', 'irpj_csll_rate' => 'irpj_csll_rate', 'profit_rate' => 'profit_rate', 'overhead_rate' => 'overhead_rate', 'materials_share' => 'materials_share', 'labor_share' => 'labor_share',
        'cct_weekly_hours' => 'cct_weekly_hours', 'cct_monthly_divisor' => 'cct_monthly_divisor', 'has_employee' => 'has_employee',
        'adjustment_clause' => 'adjustment_clause', 'revision_clause' => 'revision_clause',
        'risk_matrix_clause' => 'risk_matrix_clause', 'tax_risk_assigned_to_contractor' => 'tax_risk_assigned_to_contractor',
    ];

    /** Fields whose change re-runs an enrichment step. */
    private const ENRICHMENT_INPUTS = [
        'contractor_cnpj' => 'cnpj', 'city' => 'ibge', 'state' => 'ibge',
        'contractor_tax_regime' => 'regime', 'pis_rate' => 'regime', 'cofins_rate' => 'regime', 'pis_cofins_rate' => 'regime',
    ];

    public function __construct(
        private readonly ContractAnalyzer $analyzer,
        private readonly ContractEnricher $enricher,
        private readonly PlanUsage $plan,
    ) {}

    /**
     * Confirms the current value ($changeValue = false) or sets a new one
     * (null = "not in the contract"). Every change is recorded with origin
     * "usuario". Changing the CNPJ, the city or the UF re-runs the matching
     * enrichment step for the fields that are still unreviewed.
     */
    public function reviewField(ExtractedField $field, User $user, bool $changeValue, ?string $newValue = null): ExtractedField
    {
        $this->assertDraft($field->contract);

        if ($changeValue && $newValue !== null) {
            try {
                $newValue = FieldNormalizer::normalize($field->definition(), $newValue);
            } catch (InvalidFieldValue $e) {
                throw new BusinessRuleViolation($e->getMessage(), 422, ['errors' => ['value' => [$e->getMessage()]]]);
            }
        }

        $changed = $changeValue && $newValue !== $field->value;

        $field = DB::transaction(function () use ($field, $user, $changed, $newValue) {
            if ($changed) {
                ExtractedFieldRevision::create([
                    'extracted_field_id' => $field->id,
                    'user_id' => $user->id,
                    'previous_value' => $field->value,
                    'new_value' => $newValue,
                    'source' => FieldSource::User,
                    'source_detail' => "Alterado por {$user->name}",
                ]);

                $field->value = $newValue;
                $field->source = FieldSource::User;
                $field->source_detail = "Alterado por {$user->name}";
                $field->confidence = null;
            }

            $field->corrected = $field->source === FieldSource::User && $field->value !== $field->automaticValue();
            $field->reviewed_at = now();
            $field->reviewed_by = $user->id;
            $field->save();

            return $field;
        });

        if ($changed && isset(self::ENRICHMENT_INPUTS[$field->field])) {
            $this->enricher->enrich($field->contract, [self::ENRICHMENT_INPUTS[$field->field]]);
        }

        return $field;
    }

    /**
     * @return Collection<int, Analysis>
     */
    public function confirm(Contract $contract, User $user): Collection
    {
        $this->assertDraft($contract);
        // Reviewing runs the analysis: the plan must have room for one more contract this year.
        $this->plan->ensureCanAnalyze($contract);

        /** @var Collection<string, ExtractedField> $fields */
        $fields = $contract->extractedFields()->get()->keyBy('field');
        $this->assertComplete($fields);

        $values = $fields->map(fn (ExtractedField $f) => $f->value);

        DB::transaction(function () use ($contract, $user, $values) {
            $supplier = $this->supplierFor($values);

            foreach (self::CONTRACT_COLUMNS as $key => $column) {
                $value = $values->get($key);
                $contract->setAttribute($column, in_array($key, ['tax_risk_assigned_to_contractor', 'has_employee'], true) && $value !== null ? $value === 'true' : $value);
            }

            $contract->supplier_id = $supplier->id;
            $contract->status = ContractStatus::Reviewed;
            $contract->reviewed_at = now();
            $contract->reviewed_by = $user->id;
            $contract->save();
        });

        return $this->analyzer->run($contract->refresh(), $user);
    }

    /**
     * @param  Collection<string, ExtractedField>  $fields
     */
    private function assertComplete(Collection $fields): void
    {
        $pending = collect(FieldCatalog::keys())
            ->filter(fn (string $key) => ! ($fields->get($key)?->isReviewed() ?? false))
            ->values();

        if ($pending->isNotEmpty()) {
            throw new BusinessRuleViolation(
                'Há campos ainda não conferidos. Confirme ou corrija cada campo antes de marcar o contrato como conferido.',
                422,
                ['pending_fields' => $pending->all()],
            );
        }

        $missing = collect(self::REQUIRED)->filter(fn (string $key) => $fields->get($key)?->value === null)->values();

        if ($missing->isNotEmpty()) {
            throw new BusinessRuleViolation(
                'Faltam dados obrigatórios do contrato: '.$missing->map(fn ($k) => FieldCatalog::get($k)->label)->implode(', ').'.',
                422,
                ['missing_fields' => $missing->all()],
            );
        }

        $startsOn = $fields->get('starts_on')->value;
        $endsOn = $fields->get('ends_on')?->value;

        if ($endsOn !== null && $endsOn < $startsOn) {
            throw new BusinessRuleViolation('O fim da vigência deve ser igual ou posterior ao início.', 422, ['missing_fields' => []]);
        }

        $number = $fields->get('number')->value;
        $contractId = $fields->first()->contract_id;

        if (Contract::query()->where('number', $number)->whereKeyNot($contractId)->exists()) {
            throw new BusinessRuleViolation("Já existe um contrato com o número {$number}.", 422, ['missing_fields' => []]);
        }
    }

    /**
     * Same tenant + same CNPJ = same supplier. A regime confirmed in the
     * review fills (or updates) the supplier's regime.
     *
     * @param  Collection<string, string|null>  $values
     */
    private function supplierFor(Collection $values): Supplier
    {
        $supplier = Supplier::query()->firstOrNew(['cnpj' => $values->get('contractor_cnpj')]);

        if (! $supplier->exists) {
            $supplier->legal_name = $values->get('contractor_name');
            $supplier->state = $values->get('state');
            $supplier->city = $values->get('city');
        }

        // Business module: the company's own CNPJ takes the regime the company informed, unless reviewed here.
        $tenant = Tenant::query()->find(app(TenantContext::class)->id());

        if ($values->get('contractor_tax_regime') === null && $tenant?->isCompany() && $tenant->cnpj === $supplier->cnpj && $tenant->tax_regime !== null) {
            $supplier->tax_regime = $tenant->tax_regime;
        }

        if ($values->get('contractor_tax_regime') !== null) {
            $supplier->tax_regime = $values->get('contractor_tax_regime');

            if (! $supplier->tax_regime->isSimples()) {
                $supplier->opts_regular_ibs_cbs = null; // only meaningful inside the Simples Nacional
            }
        }

        $supplier->save();

        return $supplier;
    }

    private function assertDraft(Contract $contract): void
    {
        if ($contract->status !== ContractStatus::Draft) {
            throw new BusinessRuleViolation('Este contrato já foi conferido; os campos extraídos não podem mais ser alterados.');
        }
    }
}
