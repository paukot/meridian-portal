<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DemoPersona;
use App\Models\Company;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

/**
 * Fixed tenants, accounts and a starter catalog shared by local development, demo mode and E2E tests.
 *
 * Runs in images built without dev dependencies, so it must not use factories or fake().
 */
class BasePortalSeeder extends Seeder
{
    /**
     * Discounts are keyed by minimum quantity, in basis points.
     *
     * @var list<array{sku: string, name: string, description: string, price: int, stock: int, tiers: array<int, int>, acme_price?: int}>
     */
    private const array CATALOG = [
        ['sku' => 'VALVE-200', 'name' => 'Ball valve 2 in', 'description' => 'Stainless steel ball valve, threaded ends.', 'price' => 8_450, 'stock' => 240, 'tiers' => [10 => 500, 50 => 1_200], 'acme_price' => 7_600],
        ['sku' => 'VALVE-400', 'name' => 'Gate valve 4 in', 'description' => 'Cast iron gate valve, flanged ends.', 'price' => 21_900, 'stock' => 80, 'tiers' => [5 => 400, 20 => 1_000]],
        ['sku' => 'PUMP-110', 'name' => 'Centrifugal pump 1.5 kW', 'description' => 'Single-stage pump for clean water.', 'price' => 64_500, 'stock' => 24, 'tiers' => [3 => 300], 'acme_price' => 59_900],
        ['sku' => 'PUMP-220', 'name' => 'Submersible pump 2.2 kW', 'description' => 'Drainage pump with float switch.', 'price' => 98_000, 'stock' => 12, 'tiers' => []],
        ['sku' => 'BEARING-6205', 'name' => 'Deep groove bearing 6205', 'description' => 'Sealed bearing, 25 x 52 x 15 mm.', 'price' => 1_150, 'stock' => 1_800, 'tiers' => [50 => 800, 200 => 1_500, 1_000 => 2_200], 'acme_price' => 990],
        ['sku' => 'GASKET-050', 'name' => 'Flange gasket DN50', 'description' => 'Non-asbestos gasket, PN16.', 'price' => 320, 'stock' => 5_000, 'tiers' => [100 => 1_000, 500 => 1_800]],
        ['sku' => 'FILTER-010', 'name' => 'Hydraulic filter element', 'description' => 'Return-line filter element, 10 micron.', 'price' => 4_275, 'stock' => 6, 'tiers' => [10 => 700]],
        ['sku' => 'MOTOR-300', 'name' => 'Induction motor 3 kW', 'description' => 'Three-phase motor, IE3, 1450 rpm.', 'price' => 41_200, 'stock' => 0, 'tiers' => [5 => 600]],
    ];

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

        $this->seedCatalog($apex, $acme);
    }

    /**
     * Only adds what is missing. Resetting stock or prices on a running system could put stock
     * below what open orders already hold.
     */
    private function seedCatalog(Vendor $vendor, Company $contractCompany): void
    {
        $contract = PriceList::query()->firstOrCreate([
            'vendor_id' => $vendor->id,
            'company_id' => $contractCompany->id,
            'name' => 'Acme annual contract',
        ], [
            'valid_from' => '2026-01-01 00:00:00',
            'valid_until' => null,
            'is_active' => true,
        ]);

        foreach (self::CATALOG as $entry) {
            $product = Product::query()->firstOrCreate(['vendor_id' => $vendor->id, 'sku' => $entry['sku']], [
                'name' => $entry['name'],
                'description' => $entry['description'],
                'base_price_cents' => $entry['price'],
                'currency' => $vendor->currency,
                'stock_on_hand' => $entry['stock'],
                'is_active' => true,
            ]);

            if (! $product->wasRecentlyCreated) {
                continue;
            }

            foreach ($entry['tiers'] as $minQuantity => $discountBps) {
                $product->volumeTiers()->create(['min_quantity' => $minQuantity, 'discount_bps' => $discountBps]);
            }

            if (isset($entry['acme_price'])) {
                $contract->items()->create([
                    'product_id' => $product->id,
                    'unit_price_cents' => $entry['acme_price'],
                ]);
            }
        }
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
