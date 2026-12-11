<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change of a global parameter (who, when, previous and new values).
 * Global like the parameters it audits: no tenant scope.
 *
 * @property string $parameter_table
 * @property int $parameter_id
 * @property int|null $user_id
 * @property string $action
 * @property array<string, array{from: mixed, to: mixed}> $changes
 */
class ParameterRevision extends Model
{
    public const UPDATED_AT = null;

    public const CREATED = 'criado';

    public const UPDATED = 'alterado';

    protected $fillable = ['parameter_table', 'parameter_id', 'user_id', 'action', 'changes'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
