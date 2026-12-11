<?php

namespace App\Models;

use App\Enums\UserRole;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Every user belongs to exactly one tenant.
 *
 * Users are deliberately NOT tenant-scoped: authentication has to find the
 * user before any tenant is known (the user is what defines the tenant).
 * Never list users through User::query() in tenant-facing code — go through
 * $tenant->users().
 *
 * @property int $tenant_id
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * tenant_id is intentionally not mass assignable.
     *
     * @var list<string>
     */
    protected $attributes = [
        'role' => 'usuario',
    ];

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
        ];
    }

    /** Role is never mass assignable: set it with forceFill or "php artisan equilibra:admin". */
    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    /** First access: the guided tour of the web interface was never finished nor closed. */
    public function needsOnboarding(): bool
    {
        // A user created in memory (not read back) has no column yet: same as never onboarded.
        return ($this->attributes['onboarded_at'] ?? null) === null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
