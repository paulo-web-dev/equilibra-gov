<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Notifications\PasswordResetLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Laravel\Sanctum\HasApiTokens;

/**
 * A user of a client (tenant), or the platform's super admin (no tenant).
 *
 * Users are deliberately NOT tenant-scoped: authentication has to find the
 * user before any tenant is known (the user is what defines the tenant).
 * Never list users through User::query() in tenant-facing code — go through
 * $tenant->users().
 *
 * @property int|null $tenant_id null only for the super admin
 * @property UserRole $role
 * @property Carbon|null $invited_at
 * @property int|null $invited_by
 * @property Carbon|null $invitation_accepted_at
 * @property Carbon|null $deactivated_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** Known before the first read (strict mode: a user made in memory has these columns too). */
    protected $attributes = [
        'role' => 'analista',
        'invited_at' => null,
        'invited_by' => null,
        'invitation_accepted_at' => null,
        'deactivated_at' => null,
    ];

    /**
     * tenant_id and role are intentionally not mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'onboarded_at' => 'datetime',
            'invited_at' => 'datetime',
            'invitation_accepted_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The super admin is the platform's: no tenant. Everyone else belongs to exactly one.
        static::saving(function (User $user): void {
            if ($user->isSuperAdmin() && $user->tenant_id !== null) {
                throw new InvalidArgumentException('O super administrador é da plataforma: não pertence a um cliente.');
            }

            if (! $user->isSuperAdmin() && $user->tenant_id === null) {
                throw new InvalidArgumentException('Usuário de cliente precisa de um cliente (tenant).');
            }
        });
    }

    /** Platform profile: clients, plans and the global parameters. */
    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isManager(): bool
    {
        return $this->role === UserRole::Manager;
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /** Invited and never set a password. */
    public function isPendingInvitation(): bool
    {
        return $this->invitation_accepted_at === null && $this->invited_at !== null;
    }

    /** Signs in: not deactivated, invitation (if any) accepted. */
    public function isActive(): bool
    {
        return ! $this->isDeactivated() && ! $this->isPendingInvitation();
    }

    /**
     * Same rule as isActive(), in SQL: not deactivated, invitation (if any) accepted.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at')
            ->where(fn (Builder $q) => $q->whereNotNull('invitation_accepted_at')->orWhereNull('invited_at'));
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isDeactivated() => 'Desativado',
            $this->isPendingInvitation() => 'Convite pendente',
            default => 'Ativo',
        };
    }

    /** First access: the guided tour of the web interface was never finished nor closed. */
    public function needsOnboarding(): bool
    {
        // A user created in memory (not read back) has no column yet: same as never onboarded.
        return ($this->attributes['onboarded_at'] ?? null) === null;
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** "Esqueci a senha": the e-mail in Portuguese, with the link of the web interface. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PasswordResetLink($token));
    }
}
