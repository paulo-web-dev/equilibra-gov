<?php

namespace App\Services\Reports;

use App\Domain\Balance\BalanceEstimator;
use App\Domain\Extraction\Data\FieldDefinition;
use App\Domain\Extraction\Data\FieldType;
use App\Domain\Extraction\FieldCatalog;
use App\Domain\Report\Data\RecommendationInput;
use App\Domain\Report\Data\ScenarioOutcome;
use App\Domain\Report\RecommendationEngine;
use App\Domain\Support\Format;
use App\Domain\Workweek\Data\WorkweekInput;
use App\Domain\Workweek\Data\WorkweekRules;
use App\Domain\Workweek\EmployeeRequirement;
use App\Domain\Workweek\WorkweekSimulator;
use App\Enums\AlertLevel;
use App\Enums\BalanceMethod;
use App\Enums\ClaimKind;
use App\Enums\ContractCategory;
use App\Enums\NormativeStatus;
use App\Enums\ReportCategory;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use App\Enums\TenantType;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\ExtractedField;
use App\Models\Tenant;
use App\Services\Contracts\ContractAnalyzer;
use App\Support\Cnpj;
use App\Support\ReportFormat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds the point-by-point report of one contract from its latest analysis
 * run: header and three-line summary, base (balance from the start of the
 * CBS), recommendation with the rite and a dated checklist, tax reform
 * (Senado, with TCU for comparison), 6x1, reviewed data (filled fields and
 * those the analysis lacks), annexes (calculation memories, premises and
 * sources), disclaimer and the signature block. Read-only: never calls
 * external services.
 */
final class ContractReportBuilder
{
    public const DISCLAIMER = 'Este relatório é uma estimativa técnica gerada automaticamente a partir dos dados conferidos do contrato e dos parâmetros tributários cadastrados. Não substitui a análise jurídica e contábil do caso nem o parecer da assessoria jurídica do órgão. As alíquotas de referência podem mudar até a publicação definitiva, e os valores devem ser confirmados com os documentos da contratada antes de qualquer decisão.';

    /** @param array<string, mixed> $config config('equilibra') */
    public function __construct(
        private readonly RecommendationEngine $engine,
        private readonly WorkweekSimulator $workweek,
        private readonly BalanceEstimator $balances,
        private readonly WorkweekRules $workweekRules,
        private readonly array $config,
    ) {}

    /**
     * Latest analysis run of the contract (all scenarios × years), or an empty collection.
     *
     * @return Collection<int, Analysis>
     */
    public static function latestRun(Contract $contract): Collection
    {
        $run = $contract->analyses()->latest('id')->value('run_uuid');

        return $run === null ? collect() : $contract->analyses()->where('run_uuid', $run)->orderBy('reference_year')->orderBy('scenario')->get();
    }

    /** @return array<string, mixed> */
    public function build(Contract $contract): array
    {
        $contract->loadMissing('supplier', 'extractedFields');
        $analyses = self::latestRun($contract);

        if ($analyses->isEmpty()) {
            throw new BusinessRuleViolation('O contrato ainda não tem análise: confira-o (ou rode POST /contracts/{id}/analyses) antes de gerar o relatório.', 409);
        }

        $tenant = Tenant::findOrFail($contract->tenant_id);
        $base = $this->base($contract, $analyses->first());
        $workweek = $this->workweekSection($contract, $analyses->first());
        $recommendation = $this->engine->recommend($this->recommendationInput($contract, $tenant, $analyses, $workweek))->toArray();

        return [
            'meta' => [
                'generated_at' => Carbon::now()->toIso8601String(),
                'analysis' => [
                    'run_uuid' => $analyses->first()->run_uuid,
                    'created_at' => $analyses->first()->created_at?->toIso8601String(),
                    'reference_years' => $analyses->pluck('reference_year')->unique()->values()->all(),
                ],
            ],
            'header' => $this->header($contract, $tenant),
            'summary' => $recommendation['summary'],
            // The verdict in the company's own words (Business module); null for a public body.
            'contractor_view' => $tenant->isCompany() ? $this->contractorView($recommendation) : null,
            'base' => $base,
            'reviewed_data' => $this->reviewedData($contract),
            'tax_reform' => $this->taxReform($analyses),
            'workweek' => $workweek,
            'recommendation' => $recommendation,
            'premises' => $this->premises($analyses, $workweek !== null),
            'disclaimer' => self::DISCLAIMER,
            // Filled in by hand on the printed report.
            'responsible' => ['name' => null, 'role' => null, 'date' => null],
        ];
    }

    /**
     * @param  array<string, mixed>  $recommendation
     * @return array<string, mixed>
     */
    private function contractorView(array $recommendation): array
    {
        $category = ReportCategory::from($recommendation['category']);
        $kind = ClaimKind::forCategory($category);

        return [
            'category' => $category->value,
            'label' => $category->labelFor(TenantType::Company),
            'headline' => $category->contractorHeadline(),
            'description' => $category->contractorDescription(),
            'claim_kind' => $kind?->value,
            'claim_kind_label' => $kind?->label(),
        ];
    }

    /**
     * The rebalancing base: balance executed from the start of the CBS, as
     * stored by the analysis (or estimated now for runs older than the field).
     *
     * @return array<string, mixed>
     */
    private function base(Contract $contract, Analysis $analysis): array
    {
        $balance = $analysis->inputs['balance'] ?? $this->balances->estimate(ContractAnalyzer::balanceInput($contract))->toArray();

        return [
            ...$balance,
            'base_value' => $analysis->base_value,
            'base_value_source' => $analysis->inputs['base_value_source'] ?? $balance['description'],
            'reference_only' => $balance['method'] === BalanceMethod::EndedBeforeReform->value,
        ];
    }

    /**
     * The recommendation input from the latest run (also used by the portfolio).
     *
     * @param  Collection<int, Analysis>  $analyses
     * @param  array<string, mixed>|null  $workweek
     */
    public function recommendationInput(Contract $contract, Tenant $tenant, Collection $analyses, ?array $workweek = null): RecommendationInput
    {
        $year = $analyses->isEmpty() ? null : $analyses->min('reference_year');
        $first = fn (TaxScenario $s) => $analyses->first(fn (Analysis $a) => $a->scenario === $s && $a->reference_year === $year);
        $principal = $first(TaxScenario::Primary);
        $any = $principal ?? $analyses->first();
        $workweek ??= $any === null ? null : $this->workweekSection($contract, $any);
        $balance = $any === null ? null : $this->base($contract, $any);
        $applying = array_values(array_filter($workweek['stages'] ?? [], fn (array $s) => $s['applies']));

        return new RecommendationInput(
            // A company's contract: the public body is the contracting party, not the client.
            publicBodyName: $tenant->isCompany() ? ($contract->contracting_party_name ?? 'O órgão contratante') : $tenant->legal_name,
            hasAnalysis: $any !== null,
            taxRegime: $contract->supplier?->tax_regime,
            principal: $principal === null ? null : $this->outcome($principal),
            alternative: ($alt = $first(TaxScenario::Alternative)) === null ? null : $this->outcome($alt),
            baseValue: $any?->base_value ?? $contract->balance_value ?? $contract->total_value,
            baseValueSource: $any?->inputs['base_value_source'] ?? ($contract->balance_value !== null ? 'saldo a executar' : 'valor global'),
            materialsShare: $contract->materials_share,
            endsOn: $contract->ends_on?->toDateString(),
            hasLabor: $applying !== [],
            laborIncreasePercent: $applying[0]['price_share_increase_percent'] ?? null,
            taxRiskOnContractor: (bool) $contract->tax_risk_assigned_to_contractor,
            missingFields: $this->missingFields($contract),
            missingMessages: array_values(array_unique($analyses->flatMap(fn (Analysis $a) => $a->calculable ? [] : $this->missingOf($a))->all())),
            balanceAlert: $balance['alert'] ?? null,
            parametersPending: $analyses->contains(fn (Analysis $a) => in_array($a->normative_status, [NormativeStatus::PendingEnactment, NormativeStatus::Estimate], true)),
            laborStages: array_map(fn (array $s) => ['from' => $s['from'], 'hours' => ReportFormat::hours($s['new_weekly_hours'])], $applying),
            workweekGap: $workweek['not_applicable'] ?? null,
            workweekWarnings: array_column($workweek['alerts'] ?? [], 'message'),
        );
    }

    private function outcome(Analysis $a): ScenarioOutcome
    {
        $result = $a->result ?? [];

        return new ScenarioOutcome(
            scenario: $a->scenario,
            year: $a->reference_year,
            calculable: $a->calculable,
            applicable: $a->applicable,
            direction: $a->direction,
            taxVariationPercent: $a->tax_variation_percent,
            taxVariationAmount: $a->tax_variation_amount,
            materialsBreakEven: $result['materials_break_even'] ?? null,
            blockingCodes: array_values(array_map(fn (array $al) => $al['code'], array_filter($result['alerts'] ?? [], fn (array $al) => $al['level'] === AlertLevel::Blocking->value))),
        );
    }

    /** @return list<string> */
    private function missingOf(Analysis $a): array
    {
        $blocking = array_map(fn (array $al) => $al['message'], array_filter($a->result['alerts'] ?? [], fn (array $al) => $al['level'] === AlertLevel::Blocking->value));

        return [...$a->missing, ...array_values($blocking)];
    }

    /** @return list<string> */
    private function missingFields(Contract $contract): array
    {
        $missing = [];

        if ($contract->supplier?->tax_regime === null) {
            $missing[] = 'tax_regime';
        }

        foreach (['materials_share', 'iss_rate', 'proposal_date'] as $field) {
            if ($contract->{$field} === null) {
                $missing[] = $field;
            }
        }

        if ($contract->hasDedicatedLabor() && $contract->labor_share === null) {
            $missing[] = 'labor_share';
        }

        $hasLabor = $contract->labor_share !== null && bccomp($contract->labor_share, '0', 4) > 0;
        $employee = EmployeeRequirement::check($contract->supplier?->tax_regime, $contract->has_employee);

        if (($hasLabor || $contract->hasDedicatedLabor()) && $employee->missing) {
            $missing[] = 'has_employee';
        }

        if ($hasLabor && $employee->applies && $contract->cct_weekly_hours === null) {
            $missing[] = 'cct_weekly_hours';
        }

        return $missing;
    }

    /** @return array<string, mixed> */
    private function header(Contract $contract, Tenant $tenant): array
    {
        $cnpjStep = $contract->enrichment['cnpj'] ?? null;
        $registry = $cnpjStep['data'] ?? [];

        // Business module: the client is the contractor; the public body is the contract's party.
        $publicBody = $tenant->isCompany() ? [
            'name' => $contract->contracting_party_name ?? 'Órgão contratante não informado',
            'subtype' => null,
            'subtype_label' => null,
            'cnpj' => $contract->contracting_party_cnpj === null ? null : Cnpj::format($contract->contracting_party_cnpj),
            'city' => $contract->city,
            'state' => $contract->state,
        ] : [
            'name' => $tenant->legal_name,
            'subtype' => $tenant->subtype?->value,
            'subtype_label' => $tenant->subtype?->label(),
            'cnpj' => Cnpj::format($tenant->cnpj),
            'city' => $tenant->city,
            'state' => $tenant->state->value,
        ];

        return [
            'perspective' => $tenant->isCompany() ? 'contratada' : 'orgao',
            'public_body' => $publicBody,
            'contract' => [
                'id' => $contract->id,
                'number' => $contract->number,
                'object' => $contract->object,
                'category' => $contract->category?->value,
                'category_label' => $contract->category?->label(),
                'status' => $contract->status->value,
                'status_label' => $contract->status->label(),
                'procurement_process' => $contract->procurement_process,
                'total_value' => $contract->total_value,
                'balance_value' => $contract->balance_value,
                'starts_on' => $contract->starts_on?->toDateString(),
                'ends_on' => $contract->ends_on?->toDateString(),
                'proposal_date' => $contract->proposal_date?->toDateString(),
            ],
            'supplier' => [
                'name' => $contract->supplier?->legal_name,
                'cnpj' => $contract->supplier === null ? null : Cnpj::format($contract->supplier->cnpj),
                'tax_regime' => $contract->supplier?->tax_regime?->value,
                'tax_regime_label' => $contract->supplier?->tax_regime?->label() ?? 'Não informado',
            ],
            'registry' => isset($registry['consulted_at']) ? [
                'consulted' => true,
                'status' => $registry['registration_status'] ?? null,
                'status_date' => $registry['registration_status_date'] ?? null,
                'legal_name' => $registry['legal_name'] ?? null,
                'simples' => $registry['simples'] ?? null,
                'mei' => $registry['mei'] ?? null,
                'consulted_at' => $registry['consulted_at'],
                'source' => $registry['source'] ?? 'Receita Federal via BrasilAPI',
                'description' => $this->registryLine($registry),
            ] : [
                'consulted' => false,
                'description' => $cnpjStep === null
                    ? 'Não consultada (contrato cadastrado sem extração; a consulta roda no enriquecimento do rascunho).'
                    : 'Consulta sem resultado: '.($cnpjStep['alerts'][0]['message'] ?? $cnpjStep['status'] ?? 'indisponível').'.',
            ],
        ];
    }

    /** @param array<string, mixed> $registry */
    private function registryLine(array $registry): string
    {
        $status = $registry['registration_status'] ?? 'situação não informada';
        $line = 'Situação cadastral: '.$status;

        if (! empty($registry['registration_status_date'])) {
            $line .= ' desde '.$this->br($registry['registration_status_date']);
        }

        if (($registry['mei']['opted'] ?? null) === true) {
            $line .= '; optante pelo MEI';
        } elseif (($registry['simples']['opted'] ?? null) === true) {
            $line .= '; optante pelo Simples Nacional';
        } elseif (($registry['simples']['opted'] ?? null) === false) {
            $line .= '; não optante pelo Simples Nacional';
        }

        return $line.sprintf(' (%s, consulta em %s).', $registry['source'] ?? 'Receita Federal via BrasilAPI', $this->br(substr((string) $registry['consulted_at'], 0, 10)));
    }

    /** @return list<array<string, mixed>> */
    private function reviewedData(Contract $contract): array
    {
        $fields = $contract->extractedFields->keyBy('field');
        $required = array_map(fn (string $f) => $f === 'tax_regime' ? 'contractor_tax_regime' : $f, $this->missingFields($contract));
        $rows = [];

        foreach (FieldCatalog::all() as $definition) {
            /** @var ExtractedField|null $field */
            $field = $fields->get($definition->key);
            $value = $field !== null ? $field->value : $this->contractValue($contract, $definition->key);
            $lacking = $value === null && in_array($definition->key, $required, true);

            // Empty fields the analysis does not need (most of the BDI) are left out.
            if ($value === null && ! $lacking) {
                continue;
            }

            $rows[] = [
                'field' => $definition->key,
                'label' => $definition->label,
                'value' => $value,
                'display' => $value === null ? 'Falta para a análise' : $this->display($definition, $value),
                'missing_for_analysis' => $lacking,
                'source' => $field?->source->value ?? 'usuario',
                'source_label' => $field?->source->label() ?? 'Usuário',
                'source_detail' => $field !== null ? $this->sourceDetail($field) : 'Cadastro do contrato',
                'page' => $field !== null && $field->source->value === 'ia' ? $field->ai_page : null,
                'confidence' => $field?->confidence?->value,
                'confidence_label' => $field?->confidence?->label(),
                'corrected' => (bool) $field?->corrected,
            ];
        }

        return $rows;
    }

    private function sourceDetail(ExtractedField $field): ?string
    {
        if ($field->source->value === 'ia' && $field->ai_page !== null && $field->source_detail === null) {
            return 'Página '.$field->ai_page;
        }

        return $field->source_detail;
    }

    private function contractValue(Contract $contract, string $key): ?string
    {
        $value = match ($key) {
            'contractor_name' => $contract->supplier?->legal_name,
            'contractor_cnpj' => $contract->supplier?->cnpj,
            'contractor_tax_regime' => $contract->supplier?->tax_regime?->value,
            default => $contract->getAttribute($key),
        };

        return match (true) {
            $value === null => null,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'true' : 'false',
            default => (string) $value,
        };
    }

    private function display(FieldDefinition $definition, string $value): string
    {
        return match ($definition->type) {
            FieldType::Money => Format::money($value),
            FieldType::Percent => Format::percent($value, 2),
            FieldType::Date => $this->br($value),
            FieldType::Cnpj => Cnpj::format($value),
            FieldType::Hours => ReportFormat::hours($value).($definition->key === 'cct_weekly_hours' ? 'h' : ''),
            FieldType::Boolean => $value === 'true' ? 'Sim' : 'Não',
            FieldType::Choice => match ($definition->key) {
                'category' => ContractCategory::tryFrom($value)?->label() ?? $value,
                'contractor_tax_regime' => TaxRegime::tryFrom($value)?->label() ?? $value,
                default => $value,
            },
            default => $value,
        };
    }

    /**
     * @param  Collection<int, Analysis>  $analyses
     * @return array<string, mixed>
     */
    private function taxReform(Collection $analyses): array
    {
        $years = [];

        foreach ($analyses->groupBy('reference_year') as $year => $rows) {
            $scenarios = [];

            foreach (TaxScenario::cases() as $scenario) {
                $a = $rows->first(fn (Analysis $r) => $r->scenario === $scenario);
                $scenarios[$scenario->value] = $a === null ? null : $this->scenario($a);
            }

            $years[] = ['year' => (int) $year, 'scenarios' => $scenarios];
        }

        $first = $analyses->first();

        return [
            'base_value' => $first->base_value,
            'base_value_source' => $first->inputs['base_value_source'] ?? null,
            'years' => $years,
        ];
    }

    /** @return array<string, mixed> */
    private function scenario(Analysis $a): array
    {
        $result = $a->result ?? [];

        return [
            'scenario' => $a->scenario->value,
            'scenario_label' => $a->scenario->label(),
            'source_label' => $a->scenario->sourceLabel(),
            'calculable' => $a->calculable,
            'applicable' => $a->applicable,
            'tax_parameter' => $result['tax_parameter'] ?? null,
            'pis_cofins_regime' => $result['pis_cofins_regime'] ?? null,
            'premises' => $result['premises'] ?? null,
            'burden_before' => $result['burden_before'] ?? null,
            'burden_after' => $result['burden_after'] ?? null,
            'tax_variation' => $result['tax_variation'] ?? null,
            'labor_variation' => $result['labor_variation'] ?? null,
            'combined' => $result['combined'] ?? null,
            'materials_break_even' => $result['materials_break_even'] ?? null,
            'direction' => $result['direction'] ?? null,
            'alerts' => $result['alerts'] ?? [],
            'missing' => $a->missing,
            'memory' => $result['memory'] ?? [],
        ];
    }

    /**
     * 6x1 stages (42h and 40h) on the analysis base, independent of the tax
     * result. Null when the contract has no labor share.
     *
     * @return array<string, mixed>|null
     */
    private function workweekSection(Contract $contract, Analysis $analysis): ?array
    {
        $share = $contract->labor_share;

        if ($share === null || bccomp($share, '0', 4) <= 0) {
            return null;
        }

        $deadline = $this->config['report']['labor_amendment_deadline'];
        $section = [
            'labor_share' => $share,
            'cct_weekly_hours' => $contract->cct_weekly_hours,
            'cct_monthly_divisor' => $contract->cct_monthly_divisor,
            'amendment_deadline' => $deadline,
            'amendment_source' => $this->config['report']['labor_amendment_source'],
            'stages' => [],
            'missing' => [],
            'notes' => [],
            'has_employee' => $contract->has_employee,
            'not_applicable' => null,
            'alerts' => [],
        ];

        // MEI / Simples Nacional: the workweek only applies with an employee in the execution.
        $employee = EmployeeRequirement::check($contract->supplier?->tax_regime, $contract->has_employee);

        if (! $employee->applies) {
            $section['not_applicable'] = $employee->reason;
            $section['tax_base_reconciliation'] = null;

            return $section;
        }

        if ($employee->note !== null) {
            $section['notes'][] = $employee->note;
        }

        $section['alerts'] = ($incoherence = EmployeeRequirement::incoherence($contract->supplier?->tax_regime, $contract->has_employee, $contract->hasDedicatedLabor())) === null
            ? []
            : [['code' => 'has_employee_incoherent', 'level' => AlertLevel::Warning->value, 'level_label' => AlertLevel::Warning->label(), 'message' => $incoherence]];

        if ($contract->cct_weekly_hours === null) {
            $section['missing'][] = 'Jornada semanal da convenção coletiva (cct_weekly_hours): impacto da escala 6x1 não calculado.';

            return $section;
        }

        $divisor = $contract->cct_monthly_divisor;

        if ($divisor === null) {
            $divisor = bcmul($contract->cct_weekly_hours, '5', 2);
            $section['notes'][] = "Divisor mensal da convenção coletiva não informado: adotado jornada × 5 = {$divisor}.";
        }

        foreach ($this->workweekRules->stages as $stage) {
            $from = $stage->from->format('Y-m-d');
            // Counted from the stage itself (16/12/2026 includes 16 to 31/12/2026): the
            // cut at 01/01/2027 only applies to the tax part.
            $balance = $this->balances->estimate(ContractAnalyzer::balanceInput($contract), $from);

            if (bccomp($balance->amount, '0', 2) <= 0) {
                $section['stages'][] = [
                    'from' => $from,
                    'max_weekly_hours' => $stage->maxWeeklyHours,
                    'legal_source' => $stage->legalSource,
                    'applies' => false,
                    'balance' => $balance->toArray(),
                    'reason' => $balance->calculation,
                ];

                continue;
            }

            $laborCost = bcdiv(bcmul($balance->amount, $share, 6), '100', 2);
            $result = $this->workweek->simulate(new WorkweekInput(
                laborCost: $laborCost,
                cctWeeklyHours: $contract->cct_weekly_hours,
                cctMonthlyDivisor: $divisor,
                referenceDate: $stage->from->format('Y-m-d'),
            ));

            $section['stages'][] = [
                'from' => $from,
                'max_weekly_hours' => $stage->maxWeeklyHours,
                'legal_source' => $stage->legalSource,
                'applies' => true,
                // Balance executed from the stage on (labor cost = balance × labor share).
                'balance' => $balance->toArray(),
                'labor_cost' => $laborCost,
                'new_weekly_hours' => $result->newWeeklyHours,
                'new_monthly_divisor' => $result->newMonthlyDivisor,
                'hours_variation_percent' => $result->hoursVariationPercent,
                'labor_cost_after' => $result->laborCostAfter,
                'cost_increase' => $result->costIncrease,
                // Share of the 2026 price: labor share × hours variation.
                'price_share_increase_percent' => bcadd(bcdiv(bcmul($share, $result->hoursVariationPercent, 8), '100', 8), '0', 4),
                'memory' => $result->memory,
            ];
        }

        $section['tax_base_reconciliation'] = $this->taxBaseReconciliation($contract, $analysis, $section['stages'], $divisor);

        return $section;
    }

    /**
     * The "combined with the workweek" line of the tax part uses the tax base
     * (balance from 01/01/2027); a stage starting earlier (42h, 16/12/2026) is
     * costed here on a larger balance. Explains the two amounts side by side.
     *
     * @param  list<array<string, mixed>>  $stages
     * @return array{stage: string, from: string, tax_base: string, tax_base_increase: string, stage_increase: string, difference: string, text: string}|null
     */
    private function taxBaseReconciliation(Contract $contract, Analysis $analysis, array $stages, string $divisor): ?array
    {
        $reformStart = (string) $this->config['report']['reform_start'];
        $base = $analysis->inputs['base_value'] ?? null;
        $combined = $analysis->result['combined']['amount'] ?? null;
        $stage = collect($stages)->first(fn (array $s) => $s['applies'] && $s['from'] < $reformStart);

        if ($stage === null || $base === null || $combined === null || ($analysis->inputs['balance']['method'] ?? null) === 'encerrado_antes_da_cbs') {
            return null;
        }

        // Same stage, costed on the tax base, as the combined line does.
        $laborCost = bcdiv(bcmul((string) $base, (string) $contract->labor_share, 6), '100', 2);
        $onBase = $this->workweek->simulate(new WorkweekInput(
            laborCost: $laborCost,
            cctWeeklyHours: $contract->cct_weekly_hours,
            cctMonthlyDivisor: $divisor,
            referenceDate: $stage['from'],
        ))->costIncrease;
        $difference = bcsub($stage['cost_increase'], $onBase, 2);
        $hours = ReportFormat::hours($stage['new_weekly_hours']);

        return [
            'stage' => $stage['legal_source'],
            'from' => $stage['from'],
            'tax_base' => (string) $base,
            'tax_base_increase' => $onBase,
            'stage_increase' => $stage['cost_increase'],
            'difference' => $difference,
            'text' => sprintf(
                'Etapa de %sh: o acréscimo é de %s nesta seção, sobre o saldo desde %s (%s), e de %s dentro da conta "Combinado com a jornada" da reforma tributária, que usa a base da parte tributária (saldo a partir de %s, %s). A diferença, %s, é a mão de obra de %s a %s, anterior à CBS: entra na repactuação da jornada, mas não na conta combinada. O percentual é o mesmo nos dois casos.',
                $hours, ReportFormat::money($stage['cost_increase'], true), ReportFormat::date($stage['from']), ReportFormat::money($stage['balance']['amount']),
                ReportFormat::money($onBase, true), ReportFormat::date($reformStart), ReportFormat::money((string) $base),
                ReportFormat::money($difference), ReportFormat::date($stage['from']), ReportFormat::date(Carbon::parse($reformStart)->subDay()->format('Y-m-d')),
            ),
        ];
    }

    /**
     * @param  Collection<int, Analysis>  $analyses
     * @return array{assumptions: list<string>, sources: list<string>}
     */
    private function premises(Collection $analyses, bool $labor): array
    {
        $assumptions = $analyses->flatMap(fn (Analysis $a) => $a->result['assumptions'] ?? [])->unique()->values()->all();
        $parameters = $analyses->sortBy(fn (Analysis $a) => [$a->reference_year, $a->scenario === TaxScenario::Primary ? 0 : 1])->map(fn (Analysis $a) => isset($a->result['tax_parameter'])
            ? sprintf('%d, %s (%s): %s — %s.', $a->reference_year, $a->scenario->sourceLabel(), $a->scenario->label(), $a->result['tax_parameter']['description'], $a->result['tax_parameter']['normative_status_label'])
            : null)->filter()->unique()->values()->all();

        $sources = [
            'LC 214/2025, arts. 373 a 377 (reequilíbrio de contratos administrativos): art. 374 (carga tributária efetiva; § 2º: aplica-se mesmo com o risco tributário na contratada), art. 375 (revisão de ofício), art. 376 (pedido da contratada: prazos, instrução, ajuste provisório), art. 377 (legislação de regência).',
            'Método de cálculo: '.$this->config['rebalancing']['method_source'].'.',
            ...array_map(fn (string $p) => 'Parâmetros '.$p, $parameters),
            sprintf('PIS/Cofins em 2026: cumulativo %s + %s (%s); não cumulativo %s + %s (%s).',
                Format::percent($this->config['legacy_taxes']['cumulative']['pis'], 2), Format::percent($this->config['legacy_taxes']['cumulative']['cofins'], 2), $this->config['legacy_taxes']['cumulative']['source'],
                Format::percent($this->config['legacy_taxes']['non_cumulative']['pis'], 2), Format::percent($this->config['legacy_taxes']['non_cumulative']['cofins'], 2), $this->config['legacy_taxes']['non_cumulative']['source']),
            sprintf('Critério de priorização: %s (saldo abaixo de %s = prioridade baixa; custo estimado de instrução de %s por processo, %s h × %s; fonte conferida em %s).',
                $this->config['report']['priority_source'], Format::money($this->config['report']['priority_balance_threshold']), Format::money($this->config['report']['instruction_cost']),
                $this->config['report']['instruction_hours'], Format::money($this->config['report']['instruction_hourly_cost']), $this->br($this->config['report']['priority_source_verified_on'])),
        ];

        if ($labor) {
            $sources[] = sprintf('Jornada: %s; %s. Aditivo: %s (até %s; fonte conferida em %s). Repactuação: Lei 14.133/2021, art. 135.',
                $this->config['workweek']['baseline_source'],
                implode('; ', array_map(fn (array $s) => $s['source'].', a partir de '.$this->br($s['from']), $this->config['workweek']['stages'])),
                $this->config['report']['labor_amendment_source'], $this->br($this->config['report']['labor_amendment_deadline']), $this->br($this->config['report']['labor_amendment_source_verified_on']));
        }

        return ['assumptions' => array_values($assumptions), 'sources' => $sources];
    }

    private function br(string $date): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));

        return $parsed === false ? $date : $parsed->format('d/m/Y');
    }
}
