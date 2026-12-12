<?php

namespace App\Http\Requests\Admin;

use App\Enums\BrazilianState;
use App\Enums\GovernmentSphere;
use App\Enums\PublicBodySubtype;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantType;
use App\Models\Tenant;
use App\Rules\ValidCnpj;
use App\Support\Cnpj;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Client form of the ADM module (create also asks for the first manager). */
class TenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cnpj')) && Cnpj::isValid($this->input('cnpj'))) {
            $this->merge(['cnpj' => Cnpj::normalize($this->input('cnpj'))]);
        }

        foreach (['population', 'max_users', 'max_analyses_per_year', 'max_contracts'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => preg_replace('/[.\s]/', '', $this->input($key))]);
            }
        }
    }

    public function rules(): array
    {
        $current = $this->route('tenant');
        $publicBody = $this->input('type') === TenantType::PublicBody->value;
        $limit = ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
            if ($value !== 'sem_limite' && ! ctype_digit((string) $value)) {
                $fail('O campo :attribute deve ser um número inteiro (ou "sem limite").');
            }
        }];

        return [
            'type' => ['required', Rule::enum(TenantType::class)],
            'subtype' => [$publicBody ? 'required' : 'prohibited', 'nullable', Rule::enum(PublicBodySubtype::class)],
            'sphere' => [$publicBody ? 'required' : 'prohibited', 'nullable', Rule::enum(GovernmentSphere::class)],
            'legal_name' => ['required', 'string', 'max:255'],
            'cnpj' => ['required', 'string', new ValidCnpj, Rule::unique('tenants', 'cnpj')->ignore($current instanceof Tenant ? $current->id : null)],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', Rule::enum(BrazilianState::class)],
            'population' => ['nullable', 'integer', 'min:1', 'max:20000000'],
            'plan' => ['nullable', Rule::enum(SubscriptionPlan::class), function (string $attribute, mixed $value, \Closure $fail) {
                $plan = SubscriptionPlan::tryFrom((string) $value);
                $type = TenantType::tryFrom((string) $this->input('type'));

                if ($plan !== null && $type !== null && ! $plan->fits($type)) {
                    $fail($type === TenantType::Company
                        ? 'Empresa usa os planos Gratuito, Pro, Terceirização ou Personalizado.'
                        : 'Órgão público não usa plano de empresa.');
                }
            }],
            'max_users' => $limit,
            'max_analyses_per_year' => $limit,
            'max_contracts' => $limit,
            'subscription_starts_on' => ['nullable', 'date_format:Y-m-d'],
            'subscription_ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:subscription_starts_on'],
            'subscription_status' => ['required', Rule::enum(SubscriptionStatus::class)],
            'manager_name' => [$current instanceof Tenant ? 'prohibited' : 'required', 'nullable', 'string', 'max:255'],
            'manager_email' => [$current instanceof Tenant ? 'prohibited' : 'required', 'nullable', 'email', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => 'tipo de cliente',
            'subtype' => 'tipo do órgão',
            'sphere' => 'esfera',
            'population' => 'população',
            'plan' => 'plano',
            'max_users' => 'máximo de usuários',
            'max_analyses_per_year' => 'contratos analisados por ano',
            'max_contracts' => 'contratos cadastrados',
            'subscription_starts_on' => 'início da assinatura',
            'subscription_ends_on' => 'fim da assinatura',
            'subscription_status' => 'situação da assinatura',
            'manager_name' => 'nome do gestor',
            'manager_email' => 'e-mail do gestor',
        ];
    }
}
