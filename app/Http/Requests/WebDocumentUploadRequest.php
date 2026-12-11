<?php

namespace App\Http\Requests;

use App\Enums\ContractStatus;
use App\Enums\DocumentType;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** Upload form of the web interface: one or more PDFs, same checks as the API. */
class WebDocumentUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->idOrFail();

        return [
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => [
                'required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('equilibra.extraction.max_upload_kb'),
                function (string $attribute, mixed $file, Closure $fail): void {
                    if ($file instanceof UploadedFile && ! ContractDocumentRequest::hasPdfSignature($file)) {
                        $fail('Envie os documentos em PDF.');
                    }
                },
            ],
            'type' => ['nullable', Rule::enum(DocumentType::class)],
            'force' => ['nullable', 'boolean'],
            'contract_id' => ['nullable', 'integer', Rule::exists('contracts', 'id')
                ->where('tenant_id', $tenantId)
                ->where('status', ContractStatus::Draft->value)],
        ];
    }

    public function messages(): array
    {
        return [
            'files.required' => 'Escolha pelo menos um arquivo PDF.',
            'files.max' => 'Envie no máximo 20 arquivos de cada vez.',
            'files.*.mimes' => 'Envie os documentos em PDF.',
            'files.*.mimetypes' => 'Envie os documentos em PDF.',
            'files.*.max' => 'Cada arquivo pode ter no máximo :max KB.',
            'contract_id.exists' => 'Rascunho não encontrado.',
        ];
    }
}
