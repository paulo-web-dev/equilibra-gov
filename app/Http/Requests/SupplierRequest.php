<?php

namespace App\Http\Requests;

use App\Enums\BrazilianState;
use App\Enums\TaxRegime;
use App\Models\Supplier;
use App\Rules\ValidCnpj;
use App\Support\Cnpj;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST, full payload) and update (PATCH/PUT, partial payload) of a supplier.
 */
class SupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cnpj'))) {
            $this->merge(['cnpj' => Cnpj::normalize($this->input('cnpj'))]);
        }
    }

    public function rules(): array
    {
        $presence = $this->isCreating() ? 'required' : 'sometimes';

        return [
            'cnpj' => [
                $presence, 'string', new ValidCnpj,
                Rule::unique('suppliers', 'cnpj')
                    ->where('tenant_id', app(TenantContext::class)->idOrFail())
                    ->ignore($this->supplier()),
            ],
            'legal_name' => [$presence, 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'tax_regime' => ['nullable', Rule::enum(TaxRegime::class)],
            'opts_regular_ibs_cbs' => ['nullable', 'boolean'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', Rule::enum(BrazilianState::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'cnpj.unique' => 'Já existe um fornecedor com este CNPJ.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->input('opts_regular_ibs_cbs') === null) {
                    return;
                }

                if ($this->effectiveRegime()?->isSimples() !== true) {
                    $validator->errors()->add(
                        'opts_regular_ibs_cbs',
                        'A opção pelo regime regular de IBS/CBS só se aplica a fornecedores do Simples Nacional ou MEI.',
                    );
                }
            },
        ];
    }

    /**
     * Validated attributes ready to fill the model. Leaving the Simples
     * Nacional clears the regular IBS/CBS option, which would be meaningless.
     *
     * @return array<string, mixed>
     */
    public function supplierAttributes(): array
    {
        $attributes = $this->validated();

        if ($this->effectiveRegime()?->isSimples() !== true) {
            $attributes['opts_regular_ibs_cbs'] = null;
        }

        return $attributes;
    }

    private function effectiveRegime(): ?TaxRegime
    {
        if ($this->has('tax_regime')) {
            return TaxRegime::tryFrom((string) $this->input('tax_regime'));
        }

        return $this->supplier()?->tax_regime;
    }

    private function supplier(): ?Supplier
    {
        $supplier = $this->route('supplier');

        return $supplier instanceof Supplier ? $supplier : null;
    }

    private function isCreating(): bool
    {
        return $this->isMethod('POST');
    }
}
