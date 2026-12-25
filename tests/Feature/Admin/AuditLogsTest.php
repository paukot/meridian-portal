<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->actor = User::factory()->create();
    $log = AuditLog::factory()->for($this->actor, 'actor');

    $this->ids = [];
    foreach ([
        'first' => ['2026-06-01 00:00:00', 'quote.created', 'quote'],
        'second' => ['2026-06-01 23:59:59', 'order.confirmed', 'order'],
        'third' => ['2026-06-02 00:00:00', 'quote.expired', 'quote'],
    ] as $name => [$time, $event, $type]) {
        Carbon::setTestNow($time);
        $factory = $name === 'third' ? AuditLog::factory()->bySystem() : $log;
        $this->ids[$name] = $factory->create(['event' => $event, 'auditable_type' => $type, 'auditable_id' => 1])->id;
    }
    Carbon::setTestNow();

    $this->actingAs(User::factory()->financeAdmin()->create());
});

it('filters the ledger, newest first', function (Closure $query, array $expected): void {
    $ids = array_column($this->get(route('admin.audit-logs', $query->call($this)))->assertOk()->inertiaProps('logs.data'), 'id');

    expect($ids)->toBe(array_map(fn (string $name): int => $this->ids[$name], $expected));
})->with([
    'no filter' => [fn (): array => [], ['third', 'second', 'first']],
    'event' => [fn (): array => ['event' => 'order.confirmed'], ['second']],
    'record type' => [fn (): array => ['auditable_type' => 'quote'], ['third', 'first']],
    'user' => [fn (): array => ['actor_id' => $this->actor->id], ['second', 'first']],
    'one whole day' => [fn (): array => ['from' => '2026-06-01', 'to' => '2026-06-01'], ['second', 'first']],
    'from' => [fn (): array => ['from' => '2026-06-02'], ['third']],
]);

it('rejects malformed filters', function (): void {
    $this->get('/admin/audit-logs?from=yesterday&auditable_type=App')->assertSessionHasErrors(['from', 'auditable_type']);
});
