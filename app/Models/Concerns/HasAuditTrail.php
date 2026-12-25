<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasAuditTrail
{
    /**
     * @return MorphMany<AuditLog, $this>
     */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    /**
     * Who did what, oldest first. Leaves out the changed values, which are for finance admins.
     *
     * @return list<array{id: int, event: string, actor: string|null, created_at: string|null}>
     */
    public function timeline(): array
    {
        $entries = $this->auditLogs()->with('actor')->orderBy('id')->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'actor' => $log->actor?->name,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return array_values($entries->all());
    }
}
