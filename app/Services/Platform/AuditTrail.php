<?php

namespace App\Services\Platform;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\ContractorClaim;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the audit trail of a client (audit_logs). Platform actions (by the
 * super admin, who has no tenant) are written as the client they concern.
 * While "entrar como" is on, the super admin is recorded as impersonator.
 */
final class AuditTrail
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    public function record(Tenant|int $tenant, AuditAction $action, ?User $actor, string $description, User|Tenant|ContractorClaim|null $subject = null, array $changes = [], bool $impersonator = true): AuditLog
    {
        $impersonatorId = $impersonator ? $this->impersonatorId($actor) : null;

        return $this->context->runAs($tenant, fn () => AuditLog::create([
            'user_id' => $actor?->id,
            'impersonator_id' => $impersonatorId,
            'action' => $action,
            'subject_type' => match (true) {
                $subject instanceof User => 'usuario',
                $subject instanceof Tenant => 'cliente',
                $subject instanceof ContractorClaim => 'pleito',
                default => null,
            },
            'subject_id' => $subject?->getKey(),
            'description' => mb_substr($description, 0, 500),
            'changes' => $changes === [] ? null : $changes,
            'ip_address' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]));
    }

    /** The super admin behind the current session, when it is "vendo como" the actor. */
    private function impersonatorId(?User $actor): ?int
    {
        $impersonation = app(Impersonation::class);

        return $actor !== null && $impersonation->active() && Auth::guard('web')->id() === $actor->id
            ? $impersonation->impersonator()?->id
            : null;
    }

    /**
     * Field-by-field difference, with values already as stored (enum value, Y-m-d).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $to) {
            $from = $before[$field] ?? null;

            if ((string) $from !== (string) $to || ($from === null) !== ($to === null)) {
                $changes[$field] = ['from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }
}
