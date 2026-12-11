<?php

namespace App\Models;

use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Audit trail of a field: where the value came from (IA, Receita, IBGE or a
 * user), from what, to what, and who (null for automatic sources). Append-only.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $extracted_field_id
 * @property int|null $user_id
 * @property string|null $previous_value
 * @property string|null $new_value
 * @property FieldSource $source
 * @property string|null $source_detail
 * @property Carbon $created_at
 */
class ExtractedFieldRevision extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['extracted_field_id', 'user_id', 'previous_value', 'new_value', 'source', 'source_detail', 'confidence'];

    protected function casts(): array
    {
        return ['source' => FieldSource::class, 'confidence' => Confidence::class];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
