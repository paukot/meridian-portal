<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia;

it('shows buyers their own company', function (): void {
    $company = Company::factory()->create(['credit_limit_cents' => 250_000]);

    $this->actingAs(User::factory()->for($company)->create())
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard/Index')
            ->where('auth.user.role', 'buyer')
            ->where('auth.user.company.id', $company->id)
            ->where('company.credit_limit_cents', 250_000)
            ->where('vendor', null)
            ->where('activeTotals', null));
});

it('shows vendor managers their own vendor', function (): void {
    $vendor = Vendor::factory()->create();

    $this->actingAs(User::factory()->vendorManager($vendor)->create())
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('vendor.name', $vendor->name)
            ->where('company', null)
            ->where('activeTotals', null));
});

it('shows finance admins active totals', function (): void {
    Vendor::factory()->count(2)->create();
    Vendor::factory()->inactive()->create();
    Company::factory()->create();
    Company::factory()->inactive()->create();

    $this->actingAs(User::factory()->financeAdmin()->create())
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('activeTotals', ['vendors' => 2, 'companies' => 1, 'users' => 1]));
});
