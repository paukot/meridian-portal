<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexAuditLogsRequest;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function __invoke(IndexAuditLogsRequest $request): Response
    {
        /** @var array{event?: string|null, auditable_type?: string|null, actor_id?: int|string|null, from?: string|null, to?: string|null} $filters */
        $filters = $request->validated();

        return Inertia::render('Admin/AuditLogs/Index', [
            'logs' => fn () => AuditLog::query()
                ->with('actor')
                ->when($filters['event'] ?? null, fn (Builder $query, string $event) => $query->where('event', $event))
                ->when($filters['auditable_type'] ?? null, fn (Builder $query, string $type) => $query->where('auditable_type', $type))
                ->when($filters['actor_id'] ?? null, fn (Builder $query, int|string $actorId) => $query->where('actor_id', $actorId))
                ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query
                    ->where('created_at', '>=', CarbonImmutable::parse($from, 'UTC')->startOfDay()))
                ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query
                    ->where('created_at', '<', CarbonImmutable::parse($to, 'UTC')->addDay()->startOfDay()))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString()
                ->through(fn (AuditLog $log): array => [
                    ...$log->only(['id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'metadata']),
                    'actor' => $log->actor?->only(['id', 'name', 'email']),
                    'created_at' => $log->created_at?->toIso8601String(),
                ]),
            'filters' => [
                'event' => $filters['event'] ?? null,
                'auditable_type' => $filters['auditable_type'] ?? null,
                'actor_id' => isset($filters['actor_id']) ? (int) $filters['actor_id'] : null,
                'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null,
            ],
            'events' => fn () => AuditLog::query()->distinct()->orderBy('event')->pluck('event'),
            'types' => array_keys(Relation::morphMap()),
            'actors' => fn () => User::query()
                ->whereIn('id', AuditLog::query()->select('actor_id')->whereNotNull('actor_id'))
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ]);
    }
}
