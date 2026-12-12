<?php

namespace App\Services\Claims;

use App\Domain\Claims\ClaimDeadlines;
use App\Domain\Claims\Data\Deadline;
use App\Domain\Claims\Data\DeadlineInput;
use App\Enums\AuditAction;
use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\ContractorClaim;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\AuditTrail;
use App\Services\Reports\ContractReportBuilder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * The company's filings (Business module): opens the request or the reply
 * for a contract, keeps the editable texts, moves the follow-up (status,
 * protocol, dates — with history and audit) and computes the deadlines.
 * Runs in the current tenant (the claim and the contract are scoped).
 */
final class ClaimService
{
    /** Texts every document has. */
    public const COMMON_FIELDS = ['addressee', 'contracting_party', 'process_number', 'place', 'signatory_name', 'signatory_role', 'signatory_document', 'additional_arguments'];

    /** @var array<string, list<string>> */
    public const KIND_FIELDS = [
        'pedido_reequilibrio' => ['provisional_adjustment', 'include_labor'],
        'manifestacao_reducao' => ['notice_reference', 'actual_materials_share', 'credit_notes'],
    ];

    public function __construct(
        private readonly ClaimDeadlines $deadlines,
        private readonly AuditTrail $audit,
    ) {}

    public function find(Contract $contract, ClaimKind $kind): ?ContractorClaim
    {
        return ContractorClaim::query()->where('contract_id', $contract->id)->where('kind', $kind)->first();
    }

    /**
     * The claim if it exists; otherwise one in memory with the default texts
     * (not saved: reading the page never writes; the first change saves it).
     */
    public function current(Contract $contract, ClaimKind $kind): ContractorClaim
    {
        if ($claim = $this->find($contract, $kind)) {
            return $claim;
        }

        $claim = new ContractorClaim;
        $claim->forceFill([
            'tenant_id' => $contract->tenant_id,
            'contract_id' => $contract->id,
            'kind' => $kind,
            'status' => ClaimStatus::ToFile,
            'fields' => $this->defaults($contract, $kind),
            'history' => [],
        ]);
        $claim->setRelation('contract', $contract);

        return $claim;
    }

    /** The claim of this kind for the contract, opened (saved) with the default texts on first use. */
    public function open(Contract $contract, ClaimKind $kind, ?User $user): ContractorClaim
    {
        if ($claim = $this->find($contract, $kind)) {
            return $claim;
        }

        $claim = new ContractorClaim;
        $claim->forceFill([
            'contract_id' => $contract->id,
            'kind' => $kind,
            'status' => ClaimStatus::ToFile,
            'fields' => $this->defaults($contract, $kind),
            'history' => [$this->event(ClaimStatus::ToFile, $user, 'Pleito aberto.')],
            'created_by' => $user?->id,
            'updated_by' => $user?->id,
        ])->save();

        return $claim;
    }

    /** @return array<string, mixed> */
    public function defaults(Contract $contract, ClaimKind $kind): array
    {
        $tenant = Tenant::query()->findOrFail($contract->tenant_id);

        return [
            'addressee' => 'À autoridade competente',
            'contracting_party' => $contract->contracting_party_name ?? '',
            'process_number' => $contract->procurement_process ?? '',
            'place' => $tenant->city,
            'signatory_name' => '',
            'signatory_role' => 'Representante legal',
            'signatory_document' => '',
            'additional_arguments' => '',
            ...($kind === ClaimKind::Request
                ? ['provisional_adjustment' => '1', 'include_labor' => '1']
                : ['notice_reference' => '', 'actual_materials_share' => '', 'credit_notes' => '']),
            'proofs_done' => [],
        ];
    }

    /**
     * Saves the editable texts (only the keys of the kind) and, for a reply,
     * the dates of the public body's notice.
     *
     * @param  array<string, mixed>  $input
     */
    public function updateFields(ContractorClaim $claim, array $input, User $user): ContractorClaim
    {
        $allowed = [...self::COMMON_FIELDS, ...self::KIND_FIELDS[$claim->kind->value]];
        $fields = $claim->fields;

        foreach ($allowed as $key) {
            if (array_key_exists($key, $input)) {
                $fields[$key] = trim((string) ($input[$key] ?? ''));
            }
        }

        if (array_key_exists('proofs_done', $input)) {
            $fields['proofs_done'] = array_values(array_unique(array_map('strval', (array) $input['proofs_done'])));
        }

        if (($fields['actual_materials_share'] ?? '') !== '') {
            $share = str_replace(['%', ' '], '', str_replace(',', '.', (string) $fields['actual_materials_share']));

            if ($share !== '' && (! is_numeric($share) || (float) $share < 0 || (float) $share > 100)) {
                throw new BusinessRuleViolation('Participação real de materiais: informe um percentual entre 0 e 100.', 422, ['errors' => ['actual_materials_share' => ['Informe um percentual entre 0 e 100.']]]);
            }

            $fields['actual_materials_share'] = $share === '' ? '' : bcadd($share, '0', 4);
        }

        $claim->fields = $fields;

        if ($claim->kind === ClaimKind::Defense) {
            foreach (['notified_on', 'response_due_on'] as $date) {
                if (array_key_exists($date, $input)) {
                    $claim->{$date} = blank($input[$date]) ? null : $input[$date];
                }
            }
        }

        if (array_key_exists('notes', $input)) {
            $claim->notes = blank($input['notes']) ? null : trim((string) $input['notes']);
        }

        $claim->updated_by = $user->id;
        $claim->save();

        return $claim;
    }

    /**
     * Moves the follow-up. Filed and later statuses need the protocol date and
     * number; decided ones, the decision date. Each change is kept in the
     * claim's history and in the client's audit trail.
     *
     * @param  array{status: string, filed_on?: string|null, protocol_number?: string|null, decided_on?: string|null, note?: string|null}  $input
     */
    public function updateStatus(ContractorClaim $claim, array $input, User $user): ContractorClaim
    {
        $from = $claim->status;
        $status = ClaimStatus::from($input['status']);

        $claim->status = $status;
        $claim->filed_on = blank($input['filed_on'] ?? null) ? $claim->filed_on : $input['filed_on'];
        $claim->protocol_number = blank($input['protocol_number'] ?? null) ? $claim->protocol_number : trim((string) $input['protocol_number']);
        $claim->decided_on = blank($input['decided_on'] ?? null) ? ($status->isDecided() ? $claim->decided_on : null) : $input['decided_on'];

        if (! $status->isDecided()) {
            $claim->decided_on = null;
        }

        if ($status === ClaimStatus::ToFile) {
            $claim->filed_on = null;
            $claim->protocol_number = null;
        }

        if ($claim->filed_on !== null && $claim->decided_on !== null && $claim->decided_on->lt($claim->filed_on)) {
            throw new BusinessRuleViolation('A data da decisão não pode ser anterior à do protocolo.', 422, ['errors' => ['decided_on' => ['A data da decisão não pode ser anterior à do protocolo.']]]);
        }

        $note = blank($input['note'] ?? null) ? null : trim((string) $input['note']);
        $claim->history = [...$claim->history, $this->event($status, $user, $note, [
            'filed_on' => $claim->filed_on?->toDateString(),
            'protocol_number' => $claim->protocol_number,
            'decided_on' => $claim->decided_on?->toDateString(),
        ])];
        $claim->updated_by = $user->id;

        try {
            $claim->save();
        } catch (InvalidArgumentException $e) {
            $field = str_contains($e->getMessage(), 'decisão') ? 'decided_on' : 'protocol_number';

            throw new BusinessRuleViolation($e->getMessage(), 422, ['errors' => [$field => [$e->getMessage()]]]);
        }

        $contract = $claim->contract()->firstOrFail();
        $this->audit->record($claim->tenant_id, AuditAction::ClaimStatusChanged, $user,
            "{$claim->kind->label()} do contrato {$contract->number}: {$from->label()} → {$status->label()}".($claim->protocol_number ? " (protocolo {$claim->protocol_number})" : '').'.',
            $claim, $from === $status ? [] : ['status' => ['from' => $from->value, 'to' => $status->value]]);

        return $claim;
    }

    /** @return list<Deadline> */
    public function deadlines(ContractorClaim $claim, ?Carbon $today = null): array
    {
        $contract = $claim->relationLoaded('contract') ? $claim->contract : $claim->contract()->firstOrFail();

        return $this->deadlines->for(new DeadlineInput(
            kind: $claim->kind,
            status: $claim->status,
            today: ($today ?? Carbon::today())->toDateString(),
            contractEndsOn: $contract->ends_on?->toDateString(),
            filedOn: $claim->filed_on?->toDateString(),
            responseDueOn: $claim->response_due_on?->toDateString(),
            decidedOn: $claim->decided_on?->toDateString(),
            laborRepactuation: self::laborApplies($contract),
        ));
    }

    /**
     * Deadlines of a contract with nothing filed yet (the claim is opened on
     * first use): the same rules, as "to file".
     *
     * @return list<Deadline>
     */
    public function pendingDeadlines(Contract $contract, ClaimKind $kind, ?Carbon $today = null): array
    {
        return $this->deadlines->for(new DeadlineInput(
            kind: $kind,
            status: ClaimStatus::ToFile,
            today: ($today ?? Carbon::today())->toDateString(),
            contractEndsOn: $contract->ends_on?->toDateString(),
            laborRepactuation: self::laborApplies($contract),
        ));
    }

    /** The latest analysis computed the workweek (a 6x1 stage within the term). */
    public static function laborApplies(Contract $contract): bool
    {
        $run = ContractReportBuilder::latestRun($contract);

        return $run->contains(fn (Analysis $a) => ! empty($a->result['workweek']));
    }

    /** @return array<string, mixed> */
    private function event(ClaimStatus $status, ?User $user, ?string $note, array $data = []): array
    {
        return array_filter([
            'status' => $status->value,
            'at' => Carbon::now()->toIso8601String(),
            'user_id' => $user?->id,
            'user' => $user?->name,
            'note' => $note,
            ...$data,
        ], fn ($v) => $v !== null);
    }
}
