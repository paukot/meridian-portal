<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PortalResetter;
use Database\Seeders\BasePortalSeeder;
use Database\Seeders\DemoPortalSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('app:bootstrap')]
#[Description('Seed an empty demo or testing database. Runs on every container start')]
class AppBootstrapCommand extends Command
{
    /**
     * The seeded accounts have a public password, so a real production database never gets them.
     */
    public function handle(): int
    {
        $isDemo = config()->boolean('meridian.demo_mode');

        if (! $isDemo && ! app()->environment('testing')) {
            $this->info('Not a demo or testing environment, so nothing was seeded.');

            return self::SUCCESS;
        }

        Cache::lock(PortalResetter::LOCK, 120)->block(60, function () use ($isDemo): void {
            if (User::query()->exists()) {
                $this->info('The database already has data.');

                return;
            }

            $this->callSilently('db:seed', ['--class' => BasePortalSeeder::class, '--force' => true]);

            if ($isDemo) {
                $this->callSilently('db:seed', ['--class' => DemoPortalSeeder::class, '--force' => true]);
            }

            $this->info('Seeded an empty database.');
        });

        return self::SUCCESS;
    }
}
