<?php

namespace App\Http\Requests;

use App\Enums\BrazilianState;
use App\Enums\ContractCategory;
use App\Models\Contract;
use App\Rules\ValidCnpj;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST, full payload) and update (PATCH/PUT, partial payload) of a contract.
 *
 * Money must be sent as a decimal with up to two places and a dot separator
 * ("1500000.00"). Strings are preferred: JSON numbers are accepted but go
 * through a float on decode.
 */
class ContractRequest extends FormRequest
{
    private const MONEY = '/^\d{1,13}(\.\d{1,2})?$/';

    private const MONEY_FIELDS = ['total_value', 'monthly_value', 'balance_value'];

    private const PERCENT_FIELDS = ['iss_rate', 'materials_share', 'labor_share', 'bdi_rate', 'pis_rate', 'cofins_rate', 'pis_cofins_rate', 'cprb_rate', 'irpj_csll_rate', 'profit_rate', 'overhead_rate'];

    private const PERCENT = '/^\d{1,3}(\.\d{1,4})?$/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach ([...self::MONEY_FIELDS, ...self::PERCENT_FIELDS] as $field) {
            $value = $this->input($field);

            if (is_int($value) || is_float($value)) {
                $this->merge([$field => (string) $value]);
            }
        }
    }

    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';
        $tenantId = app(TenantContext::class)->idOrFail();

        return [
            'supplier_id' => [
                $presence, 'integer',
                Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId),
            ],
            'number' => [
                $presence, 'string', 'max:50',
                Rule::unique('contracts', 'number')->where('tenant_id', $tenantId)->ignore($this->contract()),
            ],
            'procurement_process' => ['nullable', 'string', 'max:50'],
            'pncp_control_number' => ['nullable', 'string', 'max:50'],
            'object' => [$presence, 'string', 'max:5000'],
            'category' => [$presence, Rule::enum(ContractCategory::class)],
            'total_value' => [$presence, 'regex:'.self::MONEY],
            'monthly_value' => ['nullable', 'regex:'.self::MONEY],
            'signed_on' => ['nullable', 'date_format:Y-m-d'],
            'starts_on' => [$presence, 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'balance_value' => ['nullable', 'regex:'.self::MONEY],
            'balance_reference_date' => ['nullable', 'date_format:Y-m-d'],
            'proposal_date' => ['nullable', 'date_format:Y-m-d'],
            'ibge_city_code' => ['nullable', 'digits:7'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', Rule::enum(BrazilianState::class)],
            'iss_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,5'],
            'materials_share' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'bdi_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'pis_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'cofins_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'pis_cofins_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'cprb_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'irpj_csll_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'profit_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'overhead_rate' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'labor_share' => ['nullable', 'regex:'.self::PERCENT, 'numeric', 'between:0,100'],
            'cct_weekly_hours' => ['nullable', 'numeric', 'gt:0', 'max:44'],
            'cct_monthly_divisor' => ['nullable', 'numeric', 'gt:0', 'max:400'],
            'adjustment_clause' => ['nullable', 'string', 'max:5000'],
            'revision_clause' => ['nullable', 'string', 'max:5000'],
            'risk_matrix_clause' => ['nullable', 'string', 'max:5000'],
            'tax_risk_assigned_to_contractor' => ['nullable', 'boolean'],
            'has_employee' => ['nullable', 'boolean'],
            'contracting_party_name' => ['nullable', 'string', 'max:255'],
            'contracting_party_cnpj' => ['nullable', 'string', new ValidCnpj],
            'employee_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'real_profit_cumulative_revenue' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        $percent = 'O campo :attribute deve ser um percentual com até quatro casas decimais e ponto como separador (ex.: 5.00).';
        $money = 'O campo :attribute deve ser um valor não negativo com até duas casas decimais e ponto como separador (ex.: 1500000.00).';

        return [
            'supplier_id.exists' => 'Fornecedor não encontrado.',
            'number.unique' => 'Já existe um contrato com este número.',
            'total_value.regex' => $money,
            'monthly_value.regex' => $money,
            'balance_value.regex' => $money,
            'iss_rate.regex' => $percent,
            'materials_share.regex' => $percent,
            'bdi_rate.regex' => $percent,
            'pis_rate.regex' => $percent,
            'cofins_rate.regex' => $percent,
            'pis_cofins_rate.regex' => $percent,
            'cprb_rate.regex' => $percent,
            'irpj_csll_rate.regex' => $percent,
            'profit_rate.regex' => $percent,
            'overhead_rate.regex' => $percent,
            'labor_share.regex' => $percent,
        ];
    }

    /**
     * Validity order is checked against the stored values on partial updates.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $startsOn = $this->effectiveDate('starts_on');
                $endsOn = $this->effectiveDate('ends_on');

                if ($startsOn !== null && $endsOn !== null && $endsOn->lt($startsOn)) {
                    $validator->errors()->add('ends_on', 'O fim da vigência deve ser igual ou posterior ao início.');
                }

                // The balance only means something with the date it refers to.
                $balance = $this->has('balance_value') ? $this->input('balance_value') : $this->contract()?->balance_value;

                if ($balance !== null && $this->effectiveDate('balance_reference_date') === null) {
                    $validator->errors()->add('balance_reference_date', 'Informe a data de referência do saldo a executar (a data a que o saldo se refere).');
                }
            },
        ];
    }

    private function effectiveDate(string $field): ?Carbon
    {
        if ($this->has($field)) {
            $value = $this->input($field);

            return $value === null ? null : Carbon::createFromFormat('!Y-m-d', $value);
        }

        return $this->contract()?->getAttribute($field);
    }

    private function contract(): ?Contract
    {
        $contract = $this->route('contract');

        return $contract instanceof Contract ? $contract : null;
    }
}
