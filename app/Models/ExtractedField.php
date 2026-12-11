<?php

namespace App\Models;

use App\Domain\Extraction\Data\FieldDefinition;
use App\Domain\Extraction\Data\FieldType;
use App\Domain\Extraction\FieldCatalog;
use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A field of a contract draft: the AI answer (ai_*, never changed after the
 * extraction) and the working value, with its origin (IA, Receita, IBGE or
 * user). Every change of value or origin goes to the revisions.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $contract_id
 * @property int|null $contract_document_id
 * @property string $field
 * @property string|null $ai_value
 * @property string|null $ai_raw_value
 * @property Confidence|null $ai_confidence
 * @property string|null $ai_excerpt
 * @property int|null $ai_page
 * @property string|null $ai_reason
 * @property string|null $value
 * @property FieldSource $source
 * @property string|null $source_detail
 * @property Confidence|null $confidence
 * @property bool $corrected
 * @property Carbon|null $reviewed_at
 * @property int|null $reviewed_by
 */
class ExtractedField extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'contract_id',
        'contract_document_id',
        'field',
        'ai_value',
        'ai_raw_value',
        'ai_confidence',
        'ai_excerpt',
        'ai_page',
        'ai_reason',
        'value',
        'source',
        'source_detail',
        'confidence',
        'corrected',
        'reviewed_at',
        'reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'ai_confidence' => Confidence::class,
            'source' => FieldSource::class,
            'confidence' => Confidence::class,
            'ai_page' => 'integer',
            'corrected' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function definition(): FieldDefinition
    {
        return FieldCatalog::get($this->field);
    }

    public function isReviewed(): bool
    {
        return $this->reviewed_at !== null;
    }

    /**
     * The latest value proposed automatically (IA, Receita or IBGE): what a
     * user change is compared with to tell whether the field was corrected.
     */
    public function automaticValue(): ?string
    {
        $revision = $this->revisions()->where('source', '!=', FieldSource::User->value)->reorder()->latest('id')->first();

        return $revision === null ? $this->ai_value : $revision->new_value;
    }

    /** Value as it goes to the API: booleans as JSON booleans, everything else as string. */
    public static function present(FieldDefinition $definition, ?string $value): string|bool|null
    {
        if ($value === null || $definition->type !== FieldType::Boolean) {
            return $value;
        }

        return $value === 'true';
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<ContractDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ContractDocument::class, 'contract_document_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<ExtractedFieldRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(ExtractedFieldRevision::class)->orderBy('id');
    }
}
