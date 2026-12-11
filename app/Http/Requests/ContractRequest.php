<?php

namespace App\Http\Requests;

use App\Enums\ContractCategory;
use App\Models\Contract;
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

    private const MONEY_FIELDS = ['total_value', 'monthly_value'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (self::MONEY_FIELDS as $field) {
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
        ];
    }

    public function messages(): array
    {
        $money = 'O campo :attribute deve ser um valor não negativo com até duas casas decimais e ponto como separador (ex.: 1500000.00).';

        return [
            'supplier_id.exists' => 'Fornecedor não encontrado.',
            'number.unique' => 'Já existe um contrato com este número.',
            'total_value.regex' => $money,
            'monthly_value.regex' => $money,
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
