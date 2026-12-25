<?php

declare(strict_types=1);

use App\Jobs\GenerateInvoicePdfJob;
use App\Jobs\ProcessBulkImportChunkJob;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Attributes\Timeout;

it('works on invoices before imports', function (): void {
    expect(config('horizon.defaults.supervisor-1'))->toMatchArray([
        'queue' => ['invoices', 'default', 'notifications', 'imports'],
        'balance' => false,
    ]);
});

it('never hands a running job to a second worker', function (string $job): void {
    $timeout = (new ReflectionClass($job))->getAttributes(Timeout::class)[0]->newInstance()->timeout;
    $workerTimeout = config('horizon.defaults.supervisor-1.timeout');

    expect($timeout)->toBeLessThan($workerTimeout)
        ->and($workerTimeout)->toBeLessThan(config('queue.connections.redis.retry_after'));
})->with([GenerateInvoicePdfJob::class, ProcessBulkImportChunkJob::class]);

it('schedules the maintenance commands', function (string $command, string $expression): void {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_contains((string) $event->command, $command));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe($expression);
})->with([
    ['horizon:snapshot', '*/5 * * * *'],
    ['invoices:mark-overdue', '0 1 * * *'],
    ['invoices:retry-generation', '*/15 * * * *'],
    ['queue:prune-batches --hours=72 --unfinished=72', '30 2 * * *'],
    ['queue:prune-failed --hours=336', '30 2 * * *'],
]);

it('starts workers in every environment that runs Horizon', function (string $environment): void {
    expect(config("horizon.environments.{$environment}.supervisor-1.maxProcesses"))->toBe(2);
})->with(['production', 'local', 'testing']);
