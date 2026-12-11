<?php

namespace App\Http\Requests;

use App\Enums\DocumentType;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** Upload of a contract document (multipart/form-data). PDF only, text or scanned. */
class ContractDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->idOrFail();

        return [
            'file' => [
                'required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('equilibra.extraction.max_upload_kb'),
                // The reported MIME type comes from the client/extension; check the signature too.
                function (string $attribute, mixed $file, Closure $fail): void {
                    if ($file instanceof UploadedFile && ! self::hasPdfSignature($file)) {
                        $fail('Envie o documento em PDF.');
                    }
                },
            ],
            'type' => ['nullable', Rule::enum(DocumentType::class)], // absent: the AI identifies it
            'force' => ['nullable', 'boolean'], // extract even if the triage would skip it
            'contract_id' => ['nullable', 'integer', Rule::exists('contracts', 'id')->where('tenant_id', $tenantId)],
        ];
    }

    /** A PDF has "%PDF-" within its first 1024 bytes (ISO 32000). */
    private static function hasPdfSignature(UploadedFile $file): bool
    {
        $handle = fopen($file->getRealPath(), 'rb');

        if ($handle === false) {
            return false;
        }

        $head = (string) fread($handle, 1024);
        fclose($handle);

        return str_contains($head, '%PDF-');
    }

    public function messages(): array
    {
        return [
            'file.mimes' => 'Envie o documento em PDF.',
            'file.mimetypes' => 'Envie o documento em PDF.',
            'contract_id.exists' => 'Contrato não encontrado.',
        ];
    }
}
