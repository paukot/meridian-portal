<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Call inside the transaction that makes the change, so both are saved or neither is.
 */
class AuditLogger
{
    /**
     * Save a model and record `<type>.created` or `<type>.updated` with the fields that changed.
     * Saving without a change records nothing.
     *
     * @param  User|null  $actor  Null for work no signed-in user did.
     */
    public function saveAndRecord(Model $model, ?User $actor): void
    {
        $isNew = ! $model->exists;
        $oldValues = [];
        $newValues = [];

        foreach (array_keys($model->getDirty()) as $attribute) {
            $old = $model->getOriginal($attribute);
            $new = $model->getAttribute($attribute);

            // PostgreSQL reorders JSON keys, so an untouched array can look dirty.
            if (is_array($old) && is_array($new) && Arr::sortRecursive($old) === Arr::sortRecursive($new)) {
                continue;
            }

            $isSecret = in_array($attribute, $model->getHidden(), true);
            $oldValues[$attribute] = $isSecret ? '[hidden]' : $old;
            $newValues[$attribute] = $isSecret ? '[hidden]' : $new;
        }

        $model->save();

        if ($newValues !== []) {
            $this->record(
                $model->getMorphClass().($isNew ? '.created' : '.updated'),
                $model,
                $actor,
                $isNew ? null : $oldValues,
                $newValues,
            );
        }
    }

    /**
     * @param  User|null  $actor  Null for scheduled and queued system work.
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  array<string, mixed>|null  $metadata  Context such as a reason or shipment number.
     */
    public function record(
        string $event,
        Model $auditable,
        ?User $actor = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?array $metadata = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'auditable_type' => $auditable->getMorphClass(),
            'auditable_id' => $auditable->getKey(),
            'event' => $event,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'metadata' => $metadata,
        ]);
    }
}
