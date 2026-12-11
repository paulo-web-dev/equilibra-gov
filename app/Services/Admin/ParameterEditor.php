<?php

namespace App\Services\Admin;

use App\Exceptions\BusinessRuleViolation;
use App\Models\MunicipalParameter;
use App\Models\ParameterRevision;
use App\Models\TaxParameter;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates and edits the global parameters, recording every change with who
 * made it and the previous value. The models keep their own consistency
 * checks (ranges, overlapping validity); a refusal becomes a Portuguese message.
 */
final class ParameterEditor
{
    /** @param array<string, mixed> $data */
    public function saveTax(TaxParameter $parameter, array $data, User $user): TaxParameter
    {
        return $this->save($parameter, $data, $user);
    }

    /** @param array<string, mixed> $data */
    public function saveMunicipal(MunicipalParameter $parameter, array $data, User $user): MunicipalParameter
    {
        return $this->save($parameter, $data, $user);
    }

    /**
     * @template T of Model
     *
     * @param  T  $parameter
     * @param  array<string, mixed>  $data
     * @return T
     */
    private function save(Model $parameter, array $data, User $user): Model
    {
        $creating = ! $parameter->exists;
        $parameter->fill($data);

        // Cast values on both sides, made plain: "10.4000" → "10.5000", "2027-01-01", enum value, bool.
        $changes = [];

        foreach (array_keys($parameter->getDirty()) as $field) {
            $from = $creating ? null : self::plain($parameter->getOriginal($field));
            $to = self::plain($parameter->getAttribute($field));

            if ($from !== $to) {
                $changes[$field] = ['from' => $from, 'to' => $to];
            }
        }

        if (! $creating && $changes === []) {
            return $parameter;
        }

        try {
            DB::transaction(function () use ($parameter, $user, $creating, $changes) {
                $parameter->save();

                ParameterRevision::create([
                    'parameter_table' => $parameter->getTable(),
                    'parameter_id' => $parameter->getKey(),
                    'user_id' => $user->id,
                    'action' => $creating ? ParameterRevision::CREATED : ParameterRevision::UPDATED,
                    'changes' => $changes,
                ]);
            });
        } catch (InvalidArgumentException $e) {
            throw new BusinessRuleViolation($e->getMessage(), 422);
        }

        return $parameter;
    }

    private static function plain(mixed $value): string|bool|null
    {
        return match (true) {
            $value === null, is_bool($value) => $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof BackedEnum => (string) $value->value,
            default => (string) $value,
        };
    }
}
