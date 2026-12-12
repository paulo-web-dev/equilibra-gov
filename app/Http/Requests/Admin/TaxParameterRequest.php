<?php

namespace App\Http\Requests\Admin;

use App\Enums\NormativeStatus;
use App\Enums\TaxScenario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin form of parametros_tributarios. Percentages accept "10,4" or "10.4". */
class TaxParameterRequest extends FormRequest
{
    public const PERCENT_FIELDS = ['cbs_rate', 'ibs_rate', 'government_purchase_reducer', 'iss_icms_factor'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        foreach (self::PERCENT_FIELDS as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => str_replace(',', '.', trim($value))]);
            }
        }

        if ($this->input('valid_until') === '') {
            $this->merge(['valid_until' => null]);
        }
    }

    public function rules(): array
    {
        $percent = ['required', 'regex:/^\d{1,3}(\.\d{1,4})?$/', 'numeric', 'between:0,100'];

        return [
            'scenario' => ['required', Rule::enum(TaxScenario::class)],
            'description' => ['required', 'string', 'max:255'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'cbs_rate' => $percent,
            'ibs_rate' => $percent,
            'government_purchase_reducer' => $percent,
            'iss_icms_factor' => $percent,
            'normative_status' => ['required', Rule::enum(NormativeStatus::class)],
            'legal_source' => ['required', 'string', 'max:2000'],
        ];
    }

    /** Percentages with 4 places, as stored ("10.4" → "10.4000"). */
    public function parameterData(): array
    {
        $data = $this->validated();

        foreach (self::PERCENT_FIELDS as $field) {
            $data[$field] = bcadd($data[$field], '0', 4);
        }

        return $data;
    }

    public function messages(): array
    {
        $percent = 'Informe um percentual entre 0 e 100, com até quatro casas decimais (ex.: 10,4).';

        return [
            'cbs_rate.regex' => $percent,
            'ibs_rate.regex' => $percent,
            'government_purchase_reducer.regex' => $percent,
            'iss_icms_factor.regex' => $percent,
            'valid_until.after_or_equal' => 'O fim da vigência deve ser igual ou posterior ao início.',
        ];
    }

    public function attributes(): array
    {
        return [
            'scenario' => 'cenário',
            'description' => 'descrição',
            'valid_from' => 'início da vigência',
            'valid_until' => 'fim da vigência',
            'cbs_rate' => 'alíquota da CBS',
            'ibs_rate' => 'alíquota do IBS',
            'government_purchase_reducer' => 'redutor de compras governamentais',
            'iss_icms_factor' => 'fator de transição do ISS/ICMS',
            'normative_status' => 'status normativo',
            'legal_source' => 'fonte normativa',
        ];
    }
}
