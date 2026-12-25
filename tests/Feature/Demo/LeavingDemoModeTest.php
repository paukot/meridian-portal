<?php

declare(strict_types=1);

use App\Enums\DemoPersona;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\BasePortalSeeder;

beforeEach(function (): void {
    $this->seed(BasePortalSeeder::class);
    $this->ownAccount = User::factory()->financeAdmin()->create(['email' => 'owner@example.test']);
});

function activePersonaCount(): int
{
    return User::query()
        ->whereIn('email', array_map(fn (DemoPersona $persona): string => $persona->email(), DemoPersona::cases()))
        ->where('is_active', true)
        ->count();
}

it('deactivates the demo accounts in production with demo mode off', function (): void {
    $this->app['env'] = 'production';

    $this->artisan('app:bootstrap')->assertSuccessful();

    expect(activePersonaCount())->toBe(0)
        ->and($this->ownAccount->fresh()->is_active)->toBeTrue()
        ->and(AuditLog::query()->where('event', 'user.updated')->get())
        ->toHaveCount(4)
        ->each(fn ($log) => $log
            ->actor_id->toBeNull()
            ->old_values->toBe(['is_active' => true])
            ->new_values->toBe(['is_active' => false]));

    // CSRF protection is off only in the testing environment.
    $this->app['env'] = 'testing';
    $this->post('/login', ['email' => DemoPersona::FinanceAdmin->email(), 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('records the deactivation only once', function (): void {
    $this->app['env'] = 'production';

    $this->artisan('app:bootstrap')->assertSuccessful();
    $this->artisan('app:bootstrap')->assertSuccessful();

    expect(AuditLog::query()->where('event', 'user.updated')->count())->toBe(4);
});

it('keeps the demo accounts everywhere else', function (string $environment, bool $demoMode): void {
    $this->app['env'] = $environment;
    config(['meridian.demo_mode' => $demoMode]);

    $this->artisan('app:bootstrap')->assertSuccessful();

    expect(activePersonaCount())->toBe(4);
})->with([
    'local' => ['local', false],
    'testing' => ['testing', false],
    'production demo' => ['production', true],
]);
