<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('quotes:expire')->everyMinute()->withoutOverlapping(10);
Schedule::command('reservations:expire')->everyMinute()->withoutOverlapping(10);
Schedule::command('invoices:retry-generation')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('invoices:mark-overdue')->dailyAt('01:00');
Schedule::command('idempotency:prune')->dailyAt('02:00');
Schedule::command('queue:prune-batches --hours=72 --unfinished=72')->dailyAt('02:30');
Schedule::command('queue:prune-failed --hours=336')->dailyAt('02:30');
Schedule::command('app:demo-reset')
    ->dailyAt(config()->string('meridian.demo_reset_at'))
    ->when(fn (): bool => config()->boolean('meridian.demo_mode') && config()->boolean('meridian.demo_reset_enabled'));
