<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DemoPersona;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PortalResetter;
use Database\Seeders\BasePortalSeeder;
use Database\Seeders\DemoPortalSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

#[Signature('app:bootstrap')]
#[Description('Seed an empty demo or testing database, or close the demo accounts in production. Runs on every container start')]
class AppBootstrapCommand extends Command
{
    /**
     * The seeded accounts have a public password. Production with demo mode off never gets them, and
     * deactivates those left in a database that ran as a demo.
     */
    public function handle(AuditLogger $auditLogger): int
    {
        $isDemo = config()->boolean('meridian.demo_mode');

        if (! $isDemo && app()->isProduction()) {
            $this->deactivateDemoAccounts($auditLogger);
        }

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

    /**
     * EnsureAccountIsActive ends any session these accounts still have.
     */
    private function deactivateDemoAccounts(AuditLogger $auditLogger): void
    {
        DB::transaction(function () use ($auditLogger): void {
            $accounts = User::query()
                ->whereIn('email', array_map(fn (DemoPersona $persona): string => $persona->email(), DemoPersona::cases()))
                ->where('is_active', true)
                ->lockForUpdate()
                ->get();

            foreach ($accounts as $account) {
                $account->forceFill(['is_active' => false]);
                $auditLogger->saveAndRecord($account, null);
                $this->info("Deactivated the demo account {$account->email}.");
            }
        });
    }
}
