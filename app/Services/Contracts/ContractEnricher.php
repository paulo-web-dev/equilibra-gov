<?php

namespace App\Services\Contracts;

use App\Domain\Enrichment\BdiRegime;
use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\Data\RegimeCandidate;
use App\Domain\Enrichment\Exceptions\CompanyNotFound;
use App\Domain\Enrichment\Exceptions\RegistryUnavailable;
use App\Domain\Enrichment\RegimeFromRegistry;
use App\Domain\Enrichment\RegimeResolver;
use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Enums\AlertLevel;
use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Enums\TaxRegime;
use App\Models\Contract;
use App\Models\ExtractedField;
use App\Models\ExtractedFieldRevision;
use App\Models\Municipality;
use App\Support\Cnpj;
use App\Support\PlaceName;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Automatic enrichment of a contract draft, without AI:
 *
 * - CNPJ → Receita Federal (BrasilAPI): legal name when missing, registration
 *   status, Simples/MEI option and the ECF taxation;
 * - regime → by priority: usuário > Receita (Simples/MEI) > BDI do contrato >
 *   ECF > IA (RegimeResolver), re-run when the CNPJ or the BDI rates change;
 * - city + UF → IBGE code (and the UF, when the name is unique in Brazil).
 *
 * Rules: a reviewed field is never changed (a divergence becomes an alert);
 * a value filled automatically follows its input (it is cleared if the input
 * no longer supports it); every change is recorded with its origin. A failure
 * in any step becomes an alert and never breaks the flow.
 *
 * The result (status, data consulted and alerts) goes to contracts.enrichment.
 */
final class ContractEnricher
{
    public const STEPS = ['cnpj', 'regime', 'ibge'];

    public function __construct(private readonly CompanyRegistry $registry) {}

    /**
     * @param  list<string>  $steps
     * @return array<string, mixed>
     */
    public function enrich(Contract $contract, array $steps = self::STEPS, bool $fresh = false): array
    {
        /** @var Collection<string, ExtractedField> $fields */
        $fields = $contract->extractedFields()->get()->keyBy('field');
        $enrichment = $contract->enrichment ?? [];

        if (in_array('cnpj', $steps, true)) {
            $steps[] = 'regime'; // the regime depends on the registry
        }

        foreach (array_intersect(self::STEPS, $steps) as $step) {
            try {
                $enrichment[$step] = match ($step) {
                    'cnpj' => $this->cnpj($fields, $fresh, $enrichment['cnpj'] ?? null),
                    'regime' => $this->regime($fields, $enrichment['cnpj'] ?? null),
                    'ibge' => $this->ibge($fields),
                };
            } catch (Throwable $e) {
                report($e);
                $enrichment[$step] = $this->failed(match ($step) {
                    'cnpj' => 'Consulta do CNPJ',
                    'regime' => 'Definição do regime tributário',
                    'ibge' => 'Busca do código IBGE',
                }, $e);
            }
        }

        $enrichment['updated_at'] = now()->toIso8601String();
        $contract->enrichment = $enrichment;
        $contract->save();

        return $enrichment;
    }

    /**
     * All alerts of the last enrichment, CNPJ first.
     *
     * @param  array<string, mixed>|null  $enrichment
     * @return list<array<string, string>>
     */
    public static function alerts(?array $enrichment): array
    {
        return array_merge(...array_map(fn ($step) => $enrichment[$step]['alerts'] ?? [], self::STEPS));
    }

    /**
     * @param  Collection<string, ExtractedField>  $fields
     * @param  array<string, mixed>|null  $previous  last result of this step
     * @return array<string, mixed>
     */
    private function cnpj(Collection $fields, bool $fresh, ?array $previous): array
    {
        $cnpj = $fields->get('contractor_cnpj')?->value;

        if ($cnpj === null) {
            $this->withdraw($fields, ['contractor_name'], FieldSource::Registry);

            return $this->step('sem_cnpj', [], [new RebalancingAlert('cnpj_missing', AlertLevel::Info,
                'Sem o CNPJ da contratada a Receita não foi consultada: o regime tributário vem das outras fontes (BDI, IA) ou da conferência manual.')]);
        }

        try {
            $company = $this->registry->find($cnpj, $fresh);
        } catch (CompanyNotFound $e) {
            $this->withdraw($fields, ['contractor_name'], FieldSource::Registry);

            return $this->step('nao_encontrado', ['cnpj' => $cnpj], [new RebalancingAlert('cnpj_not_found', AlertLevel::Warning,
                'CNPJ '.Cnpj::format($cnpj).' não encontrado na Receita Federal (BrasilAPI): '.$e->getMessage().' Confira o CNPJ.')]);
        } catch (RegistryUnavailable $e) {
            // Keep the last good answer for the same CNPJ: the regime keeps its basis.
            $same = ($previous['data']['cnpj'] ?? null) === Cnpj::normalize($cnpj) && isset($previous['data']['consulted_at']);
            $kept = $same ? $previous['data'] : ['cnpj' => $cnpj];

            return $this->step('indisponivel', $kept, [new RebalancingAlert('registry_unavailable', AlertLevel::Warning,
                'Consulta à Receita Federal indisponível agora ('.$e->getMessage().').'
                .($same ? ' Mantidos os dados da consulta de '.RegimeFromRegistry::br($kept['consulted_at']).'.' : ' Confira o regime tributário manualmente.')
                .' Para tentar de novo: POST /api/contracts/{id}/enrich.')]);
        }

        $decision = RegimeFromRegistry::decide($company);

        return $this->step('consultado', $company->toArray(), [
            ...$decision->alerts,
            ...$this->applyLegalName($fields->get('contractor_name'), $company),
            ...$this->checkOptionDate($fields->get('proposal_date'), $decision->regime, $company),
        ]);
    }

    /**
     * usuário > Receita (Simples/MEI) > BDI > ECF > IA.
     *
     * @param  Collection<string, ExtractedField>  $fields
     * @param  array<string, mixed>|null  $cnpjStep
     * @return array<string, mixed>
     */
    private function regime(Collection $fields, ?array $cnpjStep): array
    {
        $field = $fields->get('contractor_tax_regime');

        if ($field === null) {
            return $this->step('sem_campo', [], []);
        }

        $company = isset($cnpjStep['data']['consulted_at']) ? CompanyRegistration::fromArray($cnpjStep['data']) : null;
        $registry = $company === null ? null : RegimeFromRegistry::decide($company);

        [$bdi, $alerts] = BdiRegime::suggest(
            $fields->get('pis_rate')?->value,
            $fields->get('cofins_rate')?->value,
            $fields->get('pis_cofins_rate')?->value,
        );

        $ai = $field->ai_value === null ? null : new RegimeCandidate(
            TaxRegime::from($field->ai_value),
            FieldSource::Ai,
            $field->revisions()->where('source', FieldSource::Ai->value)->reorder()->latest('id')->value('source_detail') ?? 'Lido no documento',
            $field->ai_confidence,
        );

        [$chosen, $resolverAlerts] = RegimeResolver::resolve($registry, $company, $bdi, $ai);
        $alerts = [...$alerts, ...$resolverAlerts];
        $current = $field->value === null ? null : TaxRegime::from($field->value);
        $data = [
            'chosen' => $chosen === null ? null : ['regime' => $chosen->regime->value, 'source' => $chosen->source->value, 'detail' => $chosen->detail],
            'candidates' => [
                'receita' => $registry?->regime?->value,
                'bdi' => $bdi?->regime->value,
                'receita_ecf' => $company === null ? null : RegimeResolver::fromEcf($company)?->regime->value,
                'ia' => $ai?->regime->value,
            ],
        ];

        // usuário: highest priority — never replaced; divergences become alerts.
        if ($field->isReviewed() || $field->source === FieldSource::User) {
            $againstRegistry = ($registry?->regime !== null && $current !== $registry->regime)
                || ($registry?->notSimples === true && $current?->isSimples() === true);

            if ($againstRegistry) {
                $alerts[] = new RebalancingAlert('regime_diverges_from_registry', AlertLevel::Warning,
                    'O regime conferido ('.($current?->label() ?? 'não informado').') diverge da Receita: '.lcfirst($registry->basis).'. Confira.');
            } elseif ($chosen !== null && $chosen->regime !== $current) {
                $alerts[] = new RebalancingAlert('regime_diverges_from_sources', AlertLevel::Info,
                    'O regime conferido ('.($current?->label() ?? 'não informado').") difere do indicado por {$chosen->source->label()} ({$chosen->regime->label()}).");
            }

            return $this->step('mantido_pelo_usuario', $data, $alerts);
        }

        if ($chosen === null) {
            if ($field->value !== null) {
                $notSimples = $registry?->notSimples === true;
                $this->apply($field, null, $notSimples ? FieldSource::Registry : $field->source,
                    $notSimples ? ucfirst($registry->basis) : 'Nenhuma fonte sustenta mais o valor anterior');
            }

            if ($ai !== null && $ai->regime->isSimples() && $registry?->notSimples === true) {
                $alerts[] = new RebalancingAlert('regime_ai_overridden', AlertLevel::Warning,
                    "O documento indicava {$ai->regime->label()}, mas a Receita informa que a contratada não é optante do Simples Nacional nem MEI. O campo foi esvaziado: escolha entre lucro presumido e lucro real.");
            }

            return $this->step('sem_regime', $data, $alerts);
        }

        $this->apply($field, $chosen->regime->value, $chosen->source, $chosen->detail, $chosen->confidence);

        if ($ai !== null && $ai->regime !== $chosen->regime) {
            $alerts[] = new RebalancingAlert('regime_ai_overridden', AlertLevel::Info,
                "O documento indicava {$ai->regime->label()}; adotado {$chosen->regime->label()} ({$chosen->source->label()}).");
        }

        return $this->step('definido', $data, $alerts);
    }

    /**
     * @return list<RebalancingAlert>
     */
    private function applyLegalName(?ExtractedField $field, CompanyRegistration $company): array
    {
        if ($field === null || $company->legalName === null) {
            return [];
        }

        $detail = "Razão social na {$company->source} (consulta em ".RegimeFromRegistry::br($company->consultedOn()).')';

        if (! $field->isReviewed() && ($field->value === null || $field->source === FieldSource::Registry)) {
            $this->apply($field, $company->legalName, FieldSource::Registry, $detail);
        }

        $read = $field->ai_value ?? ($field->source === FieldSource::Registry ? null : $field->value);

        if ($read !== null && self::comparableName($read) !== self::comparableName($company->legalName)) {
            return [new RebalancingAlert('legal_name_differs', AlertLevel::Info,
                "A razão social na Receita é \"{$company->legalName}\"; no documento consta \"{$read}\". Confira se é a mesma empresa.")];
        }

        return [];
    }

    /**
     * The registry tells the current option; the price was formed at the
     * proposal. An option after the proposal means another regime back then.
     *
     * @return list<RebalancingAlert>
     */
    private function checkOptionDate(?ExtractedField $proposal, ?TaxRegime $regime, CompanyRegistration $company): array
    {
        $since = match ($regime) {
            TaxRegime::Mei => $company->meiSince,
            TaxRegime::SimplesNacional => $company->simplesSince,
            default => null,
        };

        if ($proposal?->value === null || $since === null || $since <= $proposal->value) {
            return [];
        }

        return [new RebalancingAlert('regime_changed_after_proposal', AlertLevel::Warning,
            "A opção pelo {$regime->label()} é de ".RegimeFromRegistry::br($since).', posterior à proposta ('.RegimeFromRegistry::br($proposal->value).'): o preço pode ter sido formado em outro regime. Confira o regime da época da proposta.')];
    }

    /**
     * @param  Collection<string, ExtractedField>  $fields
     * @return array<string, mixed>
     */
    private function ibge(Collection $fields): array
    {
        $city = $fields->get('city')?->value;
        $state = $fields->get('state')?->value;
        $code = $fields->get('ibge_city_code');

        if ($city === null) {
            $this->withdraw($fields, ['ibge_city_code', 'state'], FieldSource::Ibge);

            return $this->step('sem_municipio', [], [new RebalancingAlert('city_missing', AlertLevel::Info,
                'Sem o município da prestação o código IBGE não foi buscado: informe o município ou o código.')]);
        }

        if (! Municipality::query()->exists()) {
            return $this->step('tabela_vazia', [], [new RebalancingAlert('municipalities_not_seeded', AlertLevel::Warning,
                'A tabela de municípios do IBGE está vazia (php artisan db:seed --class=MunicipalitySeeder): o código IBGE fica para preenchimento manual.')]);
        }

        // The UF filled by the IBGE step itself is not an input.
        $stateInput = $fields->get('state')?->source === FieldSource::Ibge && ! $fields->get('state')->isReviewed() ? null : $state;
        $matches = Municipality::matching($city, $stateInput);
        $place = $stateInput === null ? $city : "{$city}/{$stateInput}";

        if ($matches->count() !== 1) {
            $this->withdraw($fields, ['ibge_city_code', 'state'], FieldSource::Ibge);

            if ($matches->isEmpty()) {
                return $this->step('nao_encontrado', ['city' => $city, 'state' => $stateInput], [new RebalancingAlert('city_not_found', AlertLevel::Warning,
                    "Município \"{$place}\" não encontrado na lista do IBGE: confira o nome e a UF, ou informe o código IBGE.")]);
            }

            $list = $matches->map(fn (Municipality $m) => "{$m->name}/{$m->state} ({$m->ibge_code})")->implode(', ');

            return $this->step('ambiguo', [
                'city' => $city,
                'candidates' => $matches->map(fn (Municipality $m) => ['ibge_code' => $m->ibge_code, 'name' => $m->name, 'state' => $m->state])->all(),
            ], [new RebalancingAlert('city_ambiguous', AlertLevel::Warning,
                "Há {$matches->count()} municípios chamados \"{$city}\": informe a UF ou o código IBGE. Opções: {$list}.")]);
        }

        /** @var Municipality $municipality */
        $municipality = $matches->first();
        $detail = "IBGE: {$municipality->name}/{$municipality->state}";
        $alerts = [];

        if ($code !== null) {
            if ($code->isReviewed() || ($code->value !== null && $code->source !== FieldSource::Ibge)) {
                if ($code->value !== $municipality->ibge_code) {
                    $alerts[] = new RebalancingAlert('ibge_code_differs', AlertLevel::Warning,
                        'O código IBGE '.($code->value ?? '(vazio)')." não corresponde a {$municipality->name}/{$municipality->state} ({$municipality->ibge_code}). Confira o município e o código.");
                }
            } else {
                $this->apply($code, $municipality->ibge_code, FieldSource::Ibge, $detail);

                if ($code->ai_value !== null && $code->ai_value !== $municipality->ibge_code) {
                    $alerts[] = new RebalancingAlert('ibge_code_differs', AlertLevel::Warning,
                        "Um documento traz o código IBGE {$code->ai_value}, que não corresponde a {$municipality->name}/{$municipality->state} ({$municipality->ibge_code}). Confira o município e o código.");
                }
            }
        }

        $stateField = $fields->get('state');

        if ($stateField !== null && $stateInput === null && ! $stateField->isReviewed()) {
            $this->apply($stateField, $municipality->state, FieldSource::Ibge, "{$detail} (único município com esse nome)");
        }

        return $this->step('encontrado', ['ibge_code' => $municipality->ibge_code, 'name' => $municipality->name, 'state' => $municipality->state], $alerts);
    }

    /**
     * Sets a value with its origin and records it (no-op when nothing changes).
     */
    private function apply(ExtractedField $field, ?string $value, FieldSource $source, string $detail, ?Confidence $confidence = null): void
    {
        $confidence ??= $source->confidence();

        if ($field->value === $value && $field->source === $source && $field->source_detail === $detail && $field->confidence === $confidence) {
            return;
        }

        ExtractedFieldRevision::create([
            'extracted_field_id' => $field->id,
            'user_id' => null,
            'previous_value' => $field->value,
            'new_value' => $value,
            'source' => $source,
            'source_detail' => $detail,
            'confidence' => $confidence,
        ]);

        $field->fill(['value' => $value, 'source' => $source, 'source_detail' => $detail, 'confidence' => $confidence])->save();
    }

    /**
     * Clears values a source filled before, when its input is gone.
     *
     * @param  Collection<string, ExtractedField>  $fields
     * @param  list<string>  $keys
     */
    private function withdraw(Collection $fields, array $keys, FieldSource $source): void
    {
        foreach ($keys as $key) {
            $field = $fields->get($key);

            if ($field !== null && $field->source === $source && ! $field->isReviewed() && $field->value !== null) {
                $this->apply($field, null, $source, 'Valor anterior retirado: a consulta não o sustenta mais');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<RebalancingAlert>  $alerts
     * @return array<string, mixed>
     */
    private function step(string $status, array $data, array $alerts): array
    {
        return [
            'status' => $status,
            'data' => $data,
            'alerts' => array_map(fn (RebalancingAlert $a) => $a->toArray(), $alerts),
        ];
    }

    /** @return array<string, mixed> */
    private function failed(string $what, Throwable $e): array
    {
        return $this->step('falhou', [], [new RebalancingAlert('enrichment_failed', AlertLevel::Warning,
            "{$what} não pôde ser concluída ({$e->getMessage()}). Os campos ficam para conferência manual.")]);
    }

    private static function comparableName(string $name): string
    {
        $name = PlaceName::normalize($name);
        $name = (string) preg_replace('/[^a-z0-9 ]/', '', $name);
        $name = (string) preg_replace('/\b(ltda|me|epp|eireli|sa|s a|limitada)\b/', '', $name);

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }
}
