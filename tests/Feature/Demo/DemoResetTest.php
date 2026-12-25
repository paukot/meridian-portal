<?php

declare(strict_types=1);

use App\Enums\DemoPersona;
use App\Models\Order;
use App\Models\User;
use App\Services\PortalResetter;
use Database\Seeders\BasePortalSeeder;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    config(['meridian.demo_mode' => true, 'meridian.demo_reset_enabled' => true]);
    $this->seed(BasePortalSeeder::class);
    $this->visitor = User::query()->where('email', DemoPersona::BuyerA->email())->sole();
});

it('restores the demo data and logs the visitor out', function (): void {
    User::factory()->create(['email' => 'visitor@example.test']);

    $this->actingAs($this->visitor)->post('/demo-reset')->assertRedirect('/login')->assertSessionHas('success');

    $this->assertGuest();
    expect(User::query()->count())->toBe(4)->and(Order::query()->exists())->toBeTrue();
});

it('allows one reset per cooldown for all visitors together', function (): void {
    $this->freezeTime();
    $this->actingAs($this->visitor)->post('/demo-reset')->assertRedirect('/login');
    $other = User::query()->where('email', DemoPersona::VendorManager->email())->sole();
    $extra = User::factory()->create();

    $this->actingAs($other)->from('/dashboard')->post('/demo-reset')
        ->assertRedirect('/dashboard')
        ->assertSessionHas('error', 'The demo was reset recently. You can reset it again in 30 min.');
    expect($extra->fresh())->not->toBeNull();

    $this->travel(31)->minutes();
    $this->actingAs($other)->post('/demo-reset')->assertRedirect('/login');
    expect($extra->fresh())->toBeNull();
});

it('changes nothing while another reset is running', function (): void {
    Cache::lock(PortalResetter::LOCK, 60)->get();

    $this->actingAs($this->visitor)->from('/dashboard')->post('/demo-reset')->assertRedirect('/dashboard')->assertSessionHas('error');

    $this->assertAuthenticated();
    expect(Order::query()->exists())->toBeFalse();
});

it('does not exist unless the demo and its reset are on', function (bool $demoMode, bool $resetEnabled): void {
    config(['meridian.demo_mode' => $demoMode, 'meridian.demo_reset_enabled' => $resetEnabled]);

    $this->actingAs($this->visitor)->post('/demo-reset')->assertNotFound();

    expect(Order::query()->exists())->toBeFalse();
})->with([[false, true], [true, false]]);

it('is closed to guests', function (): void {
    $this->post('/demo-reset')->assertRedirect('/login');

    expect(Order::query()->exists())->toBeFalse();
});
