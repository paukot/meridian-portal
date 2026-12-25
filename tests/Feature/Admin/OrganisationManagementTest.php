<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->admin = User::factory()->financeAdmin()->create();
    $this->shared = [
        'name' => 'Northwind',
        'tax_id' => 'PL-123',
        'currency' => 'PLN',
        'billing_address' => ['street' => 'Długa 1', 'city' => 'Gdańsk', 'postal_code' => '80-001', 'country' => 'PL'],
        'is_active' => true,
    ];
    $this->vendorInput = [...$this->shared, 'slug' => 'northwind', 'default_tax_rate_bps' => 2_300, 'default_payment_terms_days' => 14];
    $this->companyInput = [...$this->shared, 'credit_limit_cents' => 250_000, 'auto_approve_within_credit' => true];
    $this->actingAs($this->admin);
});

it('creates and updates a vendor', function (): void {
    $this->post('/admin/vendors', $this->vendorInput)->assertSessionHasNoErrors();
    $vendor = Vendor::query()->sole();
    $this->put("/admin/vendors/{$vendor->id}", [...$this->vendorInput, 'default_tax_rate_bps' => 800])->assertSessionHasNoErrors();

    $log = AuditLog::query()->latest('id')->first();

    expect($vendor->refresh()->default_tax_rate_bps)->toBe(800)
        ->and($vendor->billing_address_json['city'])->toBe('Gdańsk')
        ->and($log?->event)->toBe('vendor.updated')
        ->and($log?->actor_id)->toBe($this->admin->id)
        // The unchanged address must not show up, although PostgreSQL returns its keys in another order.
        ->and($log?->new_values)->toBe(['default_tax_rate_bps' => 800]);
});

it('creates and updates a company with its credit settings', function (): void {
    $this->post('/admin/companies', $this->companyInput)->assertSessionHasNoErrors();
    $company = Company::query()->sole();

    expect($company->only(['credit_limit_cents', 'auto_approve_within_credit']))->toBe(['credit_limit_cents' => 250_000, 'auto_approve_within_credit' => true]);

    $this->put("/admin/companies/{$company->id}", [...$this->companyInput, 'credit_limit_cents' => 0])->assertSessionHasNoErrors();

    $log = AuditLog::query()->latest('id')->first();

    expect($log?->event)->toBe('company.updated')
        ->and($log?->old_values)->toBe(['credit_limit_cents' => 250_000])
        ->and($log?->new_values)->toBe(['credit_limit_cents' => 0]);
});

it('fixes the currency of a vendor once it has products', function (): void {
    $vendor = Vendor::factory()->create(['currency' => 'USD']);
    $url = "/admin/vendors/{$vendor->id}";

    $this->put($url, [...$this->vendorInput, 'currency' => 'EUR'])->assertSessionHasNoErrors();
    Product::factory()->for($vendor)->create(['currency' => 'EUR']);

    $this->put($url, [...$this->vendorInput, 'currency' => 'PLN'])->assertSessionHasErrors('currency');
    $this->put($url, [...$this->vendorInput, 'currency' => 'EUR', 'name' => 'Renamed'])->assertSessionHasNoErrors();

    expect($vendor->refresh()->only(['currency', 'name']))->toBe(['currency' => 'EUR', 'name' => 'Renamed']);
});

it('fixes the currency of a company once it has quotes', function (): void {
    $company = Company::factory()->create(['currency' => 'USD']);
    Quote::factory()->for($company)->create();

    $this->put("/admin/companies/{$company->id}", $this->companyInput)->assertSessionHasErrors('currency');
    $this->get("/admin/companies/{$company->id}/edit")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('company.is_currency_locked', true));
});

it('rejects invalid vendor input', function (array $input, string $field): void {
    Vendor::factory()->create(['slug' => 'taken', 'tax_id' => 'TAKEN']);

    $this->post('/admin/vendors', [...$this->vendorInput, ...$input])->assertSessionHasErrors($field);
})->with([
    'slug in use' => [['slug' => 'taken'], 'slug'],
    'slug with capitals' => [['slug' => 'North Wind'], 'slug'],
    'tax ID in use' => [['tax_id' => 'TAKEN'], 'tax_id'],
    'unsupported currency' => [['currency' => 'JPY'], 'currency'],
    'VAT over 100%' => [['default_tax_rate_bps' => 10_001], 'default_tax_rate_bps'],
    'no payment terms' => [['default_payment_terms_days' => 0], 'default_payment_terms_days'],
    'incomplete address' => [['billing_address' => ['street' => 'Long 1']], 'billing_address.city'],
]);

it('rejects a negative credit limit', function (): void {
    $this->post('/admin/companies', [...$this->companyInput, 'credit_limit_cents' => -1])->assertSessionHasErrors('credit_limit_cents');
});

it('renders the admin pages', function (string $path, string $component): void {
    Vendor::factory()->create();
    Company::factory()->create();

    $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component($component));
})->with([
    ['/admin/vendors', 'Admin/Vendors/Index'],
    ['/admin/vendors/create', 'Admin/Vendors/Form'],
    ['/admin/companies', 'Admin/Companies/Index'],
    ['/admin/companies/create', 'Admin/Companies/Form'],
    ['/admin/users', 'Admin/Users/Index'],
    ['/admin/users/create', 'Admin/Users/Form'],
    ['/admin/audit-logs', 'Admin/AuditLogs/Index'],
]);

it('answers 403 for other roles', function (string $path): void {
    $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
    $this->actingAs(User::factory()->vendorManager()->create())->get($path)->assertForbidden();
})->with(['/admin/vendors', '/admin/companies/999/edit', '/admin/users', '/admin/audit-logs']);
