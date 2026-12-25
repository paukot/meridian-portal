<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\QueryException;

it('rejects a role that does not match its tenant', function (string $role, bool $hasCompany, bool $hasVendor): void {
    $attributes = [
        'role' => $role,
        'company_id' => $hasCompany ? Company::factory()->create()->id : null,
        'vendor_id' => $hasVendor ? Vendor::factory()->create()->id : null,
    ];

    expect(fn () => User::factory()->create($attributes))
        ->toThrow(QueryException::class, 'users_role_tenant_check');
})->with([
    'buyer without a company' => ['buyer', false, false],
    'buyer with a vendor' => ['buyer', true, true],
    'vendor manager without a vendor' => ['vendor_manager', false, false],
    'vendor manager with a company' => ['vendor_manager', true, true],
    'finance admin with a company' => ['finance_admin', true, false],
    'finance admin with a vendor' => ['finance_admin', false, true],
]);

it('ignores role and tenant in mass assignment', function (): void {
    $user = (new User)->fill(['name' => 'Eve', 'role' => 'finance_admin', 'company_id' => 1, 'is_active' => true]);

    expect($user->getAttributes())->toBe(['name' => 'Eve']);
});
