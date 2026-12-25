<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('redirects guests from the dashboard to login', function (): void {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('renders the login page', function (): void {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Login')
            ->where('auth.user', null));
});

it('logs in an active user', function (): void {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

it('gives the same error for a wrong password and a deactivated account', function (string $password, bool $isActive): void {
    $user = User::factory()->create(['is_active' => $isActive]);

    $this->post('/login', ['email' => $user->email, 'password' => $password])
        ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);

    $this->assertGuest();
})->with([
    'wrong password' => ['wrong-password', true],
    'deactivated account' => ['password', false],
]);

it('requires an email and a password', function (): void {
    $this->post('/login')->assertSessionHasErrors([
        'email' => 'The email field is required.',
        'password' => 'The password field is required.',
    ]);
});

it('returns 429 after ten login attempts in a minute', function (): void {
    foreach (range(1, 10) as $attempt) {
        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertRedirect();
    }

    $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertTooManyRequests();
});

it('sends throttled Inertia logins back with a message', function (): void {
    $this->freezeTime();

    foreach (range(1, 10) as $attempt) {
        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong']);
    }

    $this->from('/login')
        ->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong'], ['X-Inertia' => 'true'])
        ->assertRedirect('/login')
        ->assertSessionHas('error', 'Too many attempts. Try again in 60 seconds.');
});

it('logs out', function (): void {
    $this->actingAs(User::factory()->create())
        ->post('/logout')
        ->assertRedirect('/login');

    $this->assertGuest();
});
