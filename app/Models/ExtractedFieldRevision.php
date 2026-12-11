<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Audit trail of a field: who changed it, from what, to what. Append-only.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $extracted_field_id
 * @property int|null $user_id
 * @property string|null $previous_value
 * @property string|null $new_value
 * @property Carbon $created_at
 */
class ExtractedFieldRevision extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['extracted_field_id', 'user_id', 'previous_value', 'new_value'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
