<?php

declare(strict_types=1);

use App\Models\User;

it('redirects guests to login', function (): void {
    $this->get('/horizon')->assertRedirect('/login');
});

it('opens Horizon for finance admins', function (): void {
    $this->actingAs(User::factory()->financeAdmin()->create())->get('/horizon')->assertOk();
});

it('returns 403 for other roles, also in the local environment', function (string $environment): void {
    $this->app->detectEnvironment(fn (): string => $environment);

    $this->actingAs(User::factory()->create())->get('/horizon')->assertForbidden();
    $this->actingAs(User::factory()->vendorManager()->create())->get('/horizon')->assertForbidden();
})->with(['local', 'production']);
