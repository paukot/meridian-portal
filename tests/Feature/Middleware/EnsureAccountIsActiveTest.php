<?php

declare(strict_types=1);

use App\Models\User;

it('ends the session of an account deactivated after login', function (): void {
    $user = User::factory()->create();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');

    $user->forceFill(['is_active' => false])->save();
    $this->app['auth']->forgetGuards();

    $this->get('/dashboard')->assertRedirect('/login')->assertSessionHas('error', 'Your account has been deactivated.');
    $this->assertGuest();
});

it('answers 401 to API clients', function (): void {
    $this->actingAs(User::factory()->inactive()->create())->getJson('/dashboard')->assertUnauthorized();
});

it('also closes Horizon', function (): void {
    $this->actingAs(User::factory()->financeAdmin()->inactive()->create())->get('/horizon')->assertRedirect('/login');
});
