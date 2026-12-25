<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DemoPersona;
use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

/**
 * Fixed tenants and accounts shared by local development, demo mode and E2E tests.
 *
 * Runs in images built without dev dependencies, so it must not use factories or fake().
 */
class BasePortalSeeder extends Seeder
{
    public function run(): void
    {
        $apex = Vendor::query()->updateOrCreate(['slug' => 'apex-supply'], [
            'name' => 'Apex Supply',
            'tax_id' => 'US-APEX-0001',
            'currency' => 'USD',
            'default_tax_rate_bps' => 2300,
            'default_payment_terms_days' => 30,
            'billing_address_json' => [
                'street' => '1200 Foundry Road',
                'city' => 'Cleveland',
                'postal_code' => '44114',
                'country' => 'US',
            ],
            'is_active' => true,
        ]);

        $acme = Company::query()->updateOrCreate(['tax_id' => 'US-ACME-0001'], [
            'name' => 'Acme Industrial',
            'currency' => 'USD',
            'credit_limit_cents' => 5_000_000,
            'auto_approve_within_credit' => false,
            'billing_address_json' => [
                'street' => '48 Harbor Street',
                'city' => 'Baltimore',
                'postal_code' => '21202',
                'country' => 'US',
            ],
            'is_active' => true,
        ]);

        $globex = Company::query()->updateOrCreate(['tax_id' => 'US-GLOBEX-0001'], [
            'name' => 'Globex Corporation',
            'currency' => 'USD',
            'credit_limit_cents' => 0,
            'auto_approve_within_credit' => false,
            'billing_address_json' => [
                'street' => '900 Market Avenue',
                'city' => 'Chicago',
                'postal_code' => '60607',
                'country' => 'US',
            ],
            'is_active' => true,
        ]);

        $this->seedUser(DemoPersona::BuyerA, 'Alice Carter', company: $acme);
        $this->seedUser(DemoPersona::BuyerB, 'Ben Ortiz', company: $globex);
        $this->seedUser(DemoPersona::VendorManager, 'Maya Lindqvist', vendor: $apex);
        $this->seedUser(DemoPersona::FinanceAdmin, 'Frank Osei');
    }

    private function seedUser(DemoPersona $persona, string $name, ?Company $company = null, ?Vendor $vendor = null): void
    {
        User::query()->firstOrNew(['email' => $persona->email()])->forceFill([
            'name' => $name,
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => $persona->role(),
            'company_id' => $company?->id,
            'vendor_id' => $vendor?->id,
            'is_active' => true,
        ])->save();
    }
}
