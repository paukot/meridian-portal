<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Quote;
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
            ->where('activeTotals', null)
            ->where('billing', null)
            ->where('nearCreditLimit', null)
            ->where('recentEvents', null));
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

it('shows buyers what they still have to pay', function (): void {
    $invoice = Invoice::factory()->overdue()->create();
    Invoice::factory()->overdue()->create();

    $this->actingAs(User::factory()->for($invoice->company)->create())
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('invoiceCounts', ['issued' => 0, 'overdue' => 1])
            ->where('billing', null)
            ->where('nearCreditLimit', null)
            ->where('recentEvents', null));
});

it('shows finance admins billing per currency and companies close to their limit', function (): void {
    $full = Company::factory()->create(['credit_limit_cents' => 1_000]);
    $roomy = Company::factory()->create(['credit_limit_cents' => 1_001]);

    foreach ([[$full, 'overdue', 'USD', 800], [$roomy, 'issued', 'USD', 800], [$full, 'paid', 'EUR', 70], [$full, 'void', 'USD', 900]] as [$company, $state, $currency, $cents]) {
        Invoice::factory()->{$state}()->create(['company_id' => $company->id, 'currency' => $currency, 'total_cents' => $cents]);
    }

    $this->actingAs(User::factory()->financeAdmin()->create())
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('billing', [
                ['currency' => 'EUR', 'billed_cents' => 70, 'overdue_cents' => 0],
                ['currency' => 'USD', 'billed_cents' => 1_600, 'overdue_cents' => 800],
            ])
            ->has('nearCreditLimit', 1)
            ->where('nearCreditLimit.0.id', $full->id)
            ->where('nearCreditLimit.0.exposure_cents', 800)
            ->has('recentEvents'));
});

it('lists only the low stock of the vendor itself', function (): void {
    $vendor = Vendor::factory()->create();
    $own = Product::factory()->for($vendor)->create(['stock_on_hand' => 1]);
    Product::factory()->create(['stock_on_hand' => 1]);

    $this->actingAs(User::factory()->vendorManager($vendor)->create())
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('lowStock', 1)
            ->where('lowStock.0.id', $own->id));
});

it('counts only the quotes of the own company or vendor', function (): void {
    $company = Company::factory()->create();
    $vendor = Vendor::factory()->create();

    foreach ([Quote::factory(), Quote::factory()->submitted(), Quote::factory()->approved()] as $quote) {
        $quote->for($company)->for($vendor)->create();
        $quote->create();
    }

    $this->actingAs(User::factory()->for($company)->create())
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('quoteCounts', ['draft' => 1, 'approved' => 1]));
    $this->actingAs(User::factory()->vendorManager($vendor)->create())
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('quoteCounts', ['submitted' => 1]));
});
