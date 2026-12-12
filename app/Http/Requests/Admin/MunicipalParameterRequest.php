<?php

namespace App\Http\Requests\Admin;

use App\Models\Municipality;
use App\Models\MunicipalParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin form of parametros_municipais: the municipality comes from the IBGE list. */
class MunicipalParameterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        $current = $this->route('municipalParameter');

        return [
            'ibge_city_code' => [
                'required', 'digits:7',
                Rule::exists('municipalities', 'ibge_code'),
                Rule::unique('parametros_municipais', 'ibge_city_code')->ignore($current instanceof MunicipalParameter ? $current->id : null),
            ],
            'iss_includes_ibs_cbs' => ['required', 'boolean'],
            'iss_rule_confirmed' => ['nullable', 'boolean'],
            'legal_source' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** City and UF filled from the IBGE list. */
    public function parameterData(): array
    {
        $data = $this->validated();
        $municipality = Municipality::query()->where('ibge_code', $data['ibge_city_code'])->firstOrFail();

        return [
            'ibge_city_code' => $data['ibge_city_code'],
            'city' => $municipality->name,
            'state' => $municipality->state,
            'iss_includes_ibs_cbs' => (bool) $data['iss_includes_ibs_cbs'],
            'iss_rule_confirmed' => (bool) ($data['iss_rule_confirmed'] ?? false),
            'legal_source' => $data['legal_source'] ?? null,
        ];
    }

    public function messages(): array
    {
        return [
            'ibge_city_code.exists' => 'Código IBGE não encontrado na lista de municípios.',
            'ibge_city_code.unique' => 'Já existe regra para este município.',
        ];
    }

    public function attributes(): array
    {
        return [
            'ibge_city_code' => 'código IBGE',
            'iss_includes_ibs_cbs' => 'base do ISS',
            'legal_source' => 'fonte',
        ];
    }
}
