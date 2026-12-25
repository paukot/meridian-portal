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
Schedule::command('idempotency:prune')->dailyAt('02:00');
