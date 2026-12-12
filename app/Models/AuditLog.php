<?php

namespace App\Models;

use App\Enums\AuditAction;
use App\Services\Platform\AuditTrail;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Who did what and when, per client: registration, plan, invitations,
 * profiles, deactivation, "entrar como". Append-only; written only by
 * {@see AuditTrail}.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id who did it (null = the system, or a guest resetting the password)
 * @property int|null $impersonator_id super admin who was "vendo como" the user
 * @property AuditAction $action
 * @property string|null $subject_type usuario | cliente
 * @property int|null $subject_id
 * @property string $description
 * @property array<string, array{from: mixed, to: mixed}>|null $changes
 * @property string|null $ip_address
 * @property Carbon|null $created_at
 */
class AuditLog extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'impersonator_id',
        'action',
        'subject_type',
        'subject_id',
        'description',
        'changes',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'changes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('A auditoria não se altera.'));
        static::deleting(fn () => throw new \LogicException('A auditoria não se apaga.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }
}
