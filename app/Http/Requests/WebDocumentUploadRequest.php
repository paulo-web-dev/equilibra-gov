<?php

namespace App\Http\Requests;

use App\Enums\ContractStatus;
use App\Enums\DocumentType;
use App\Support\UploadLimits;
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
            'files.*.max' => 'O arquivo :position passou do limite de '.UploadLimits::human((int) config('equilibra.extraction.max_upload_kb') * 1024).' por PDF. Divida o documento ou envie uma versão menor.',
            'files.*.uploaded' => 'Um dos arquivos não chegou inteiro (acima de '.UploadLimits::human(UploadLimits::perFileBytes()).' ou envio interrompido). Tente de novo com um arquivo menor.',
            'contract_id.exists' => 'Rascunho não encontrado.',
        ];
    }
}
