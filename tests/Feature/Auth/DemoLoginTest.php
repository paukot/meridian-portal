<?php

declare(strict_types=1);

use App\Enums\DemoPersona;
use App\Models\User;
use Database\Seeders\BasePortalSeeder;
use Inertia\Testing\AssertableInertia;

it('returns 404 when demo mode is off', function (array $payload): void {
    config(['meridian.demo_mode' => false]);
    $this->seed(BasePortalSeeder::class);

    $this->post('/demo-login', $payload)->assertNotFound();

    $this->assertGuest();
})->with([
    'known persona' => [['persona' => 'buyer_a']],
    'missing persona' => [[]],
]);

it('logs in as each seeded persona', function (DemoPersona $persona): void {
    config(['meridian.demo_mode' => true]);
    $this->seed(BasePortalSeeder::class);

    $this->post('/demo-login', ['persona' => $persona->value])->assertRedirect('/dashboard');

    $user = User::query()->where('email', $persona->email())->sole();
    expect($user->role)->toBe($persona->role());
    $this->assertAuthenticatedAs($user);
})->with(DemoPersona::cases());

it('returns 422 for anything outside the persona list', function (string $persona): void {
    config(['meridian.demo_mode' => true]);
    $this->seed(BasePortalSeeder::class);

    $this->postJson('/demo-login', ['persona' => $persona])->assertUnprocessable();

    $this->assertGuest();
})->with(['unknown', '1', 'finance@meridian.test']);

it('does not log in a deactivated persona', function (): void {
    config(['meridian.demo_mode' => true]);
    User::factory()->inactive()->create(['email' => DemoPersona::BuyerA->email()]);

    $this->post('/demo-login', ['persona' => 'buyer_a'])->assertNotFound();

    $this->assertGuest();
});

it('shares personas with the login page only in demo mode', function (bool $isEnabled, int $personaCount): void {
    config(['meridian.demo_mode' => $isEnabled]);

    $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('demo.enabled', $isEnabled)
        ->has('demo.personas', $personaCount));
})->with([
    'on' => [true, 4],
    'off' => [false, 0],
]);
