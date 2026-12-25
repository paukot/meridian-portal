<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware(['web', 'auth', 'role:vendor_manager,finance_admin'])->get('/role-check', fn (): string => 'ok');
});

it('returns 403 for a role that is not listed', function (): void {
    $this->actingAs(User::factory()->create())->get('/role-check')->assertForbidden();
});

it('allows every listed role', function (): void {
    $this->actingAs(User::factory()->vendorManager()->create())->get('/role-check')->assertOk();
    $this->actingAs(User::factory()->financeAdmin()->create())->get('/role-check')->assertOk();
});
