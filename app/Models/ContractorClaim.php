<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * A company's filing for one contract (Business module): the request for
 * rebalancing (LC 214/2025, art. 376) or the reply to a reduction de ofício
 * (art. 375). Holds the editable texts of the document and the follow-up:
 * status, protocol number and dates, with the history of each change.
 * Written only by App\Services\Claims\ClaimService.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $contract_id
 * @property ClaimKind $kind
 * @property ClaimStatus $status
 * @property array<string, string|null> $fields
 * @property Carbon|null $notified_on
 * @property Carbon|null $response_due_on
 * @property Carbon|null $filed_on
 * @property string|null $protocol_number
 * @property Carbon|null $decided_on
 * @property string|null $notes
 * @property list<array<string, mixed>> $history
 */
class ContractorClaim extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'notified_on' => null,
        'response_due_on' => null,
        'filed_on' => null,
        'protocol_number' => null,
        'decided_on' => null,
        'notes' => null,
        'created_by' => null,
        'updated_by' => null,
    ];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'kind' => ClaimKind::class,
            'status' => ClaimStatus::class,
            'fields' => 'array',
            'history' => 'array',
            'notified_on' => DateOnly::class,
            'response_due_on' => DateOnly::class,
            'filed_on' => DateOnly::class,
            'decided_on' => DateOnly::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ContractorClaim $claim): void {
            if ($claim->status->isFiled() && ($claim->filed_on === null || blank($claim->protocol_number))) {
                throw new InvalidArgumentException('Pleito protocolado exige a data e o número do protocolo.');
            }

            if ($claim->status->isDecided() && $claim->decided_on === null) {
                throw new InvalidArgumentException('Pleito decidido exige a data da decisão.');
            }
        });
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
