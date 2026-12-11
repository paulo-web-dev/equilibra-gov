<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A file uploaded for a contract. Stored on a private disk under the tenant's
 * own folder (tenants/{tenant_id}/...); never served by a public URL.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $contract_id
 * @property int|null $uploaded_by
 * @property DocumentType|null $type informed by the user, or detected by the AI (type_source)
 * @property string $type_source usuario | ia
 * @property DocumentType|null $detected_type
 * @property string|null $detected_type_reason
 * @property string $original_name
 * @property string $disk
 * @property string $path
 * @property int $size
 * @property string $mime_type
 * @property string $sha256
 * @property ExtractionStatus $extraction_status
 * @property string|null $extraction_error
 * @property string|null $extraction_model
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property int|null $cache_read_tokens
 * @property int|null $cache_creation_tokens
 * @property Carbon|null $extracted_at
 */
class ContractDocument extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'contract_id',
        'uploaded_by',
        'type',
        'type_source',
        'detected_type',
        'detected_type_reason',
        'original_name',
        'disk',
        'path',
        'size',
        'mime_type',
        'sha256',
        'extraction_status',
        'extraction_error',
        'extraction_model',
        'input_tokens',
        'output_tokens',
        'cache_read_tokens',
        'cache_creation_tokens',
        'extracted_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'detected_type' => DocumentType::class,
            'extraction_status' => ExtractionStatus::class,
            'size' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
            'cache_creation_tokens' => 'integer',
            'extracted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** Folder of a tenant on the private disk. */
    public static function directoryFor(int $tenantId): string
    {
        return "tenants/{$tenantId}/contract-documents";
    }
}
