<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PortalResetter;
use Database\Seeders\DemoPortalSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('app:demo-reset {--force : Run even when demo mode is off. This deletes all portal data}')]
#[Description('Replace all portal data with the demo dataset')]
class DemoResetCommand extends Command
{
    public function handle(PortalResetter $resetter): int
    {
        if (! config()->boolean('meridian.demo_mode') && ! $this->option('force')) {
            $this->error('Demo mode is off, so nothing was reset. Use --force to delete all data anyway.');

            return self::FAILURE;
        }

        $lock = Cache::lock(PortalResetter::LOCK, 120);

        if (! $lock->get()) {
            $this->error('Another reset is running.');

            return self::FAILURE;
        }

        try {
            $resetter->reset();
            $this->callSilently('db:seed', ['--class' => DemoPortalSeeder::class, '--force' => true]);
        } finally {
            $lock->release();
        }

        $this->info('The demo dataset is ready.');

        return self::SUCCESS;
    }
}
