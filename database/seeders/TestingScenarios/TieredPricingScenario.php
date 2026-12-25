<?php

declare(strict_types=1);

namespace Database\Seeders\TestingScenarios;

use App\Enums\DemoPersona;
use App\Models\PriceList;
use App\Models\Product;

/**
 * One product with a volume tier and a contract price for company A, and one with only the tier.
 */
class TieredPricingScenario extends Scenario
{
    public function build(array $overrides): array
    {
        $contracted = $this->withTier($this->product('TIER-SKU-001', 'Tier test valve', 10_000, 1_000));
        $tierOnly = $this->withTier($this->product('TIER-SKU-002', 'Tier test pump', 10_000, 1_000));

        $contract = PriceList::query()->updateOrCreate([
            'vendor_id' => $contracted->vendor_id,
            'company_id' => $this->user(DemoPersona::BuyerA)->company_id,
            'name' => 'Tier test contract',
        ], ['valid_from' => now()->subDay(), 'valid_until' => null, 'is_active' => true]);
        $contract->items()->updateOrCreate(['product_id' => $contracted->id], ['unit_price_cents' => 8_200]);

        return [
            'vendor_id' => $contracted->vendor_id,
            'contract_product_id' => $contracted->id,
            'contract_sku' => $contracted->sku,
            'tier_only_product_id' => $tierOnly->id,
            'tier_only_sku' => $tierOnly->sku,
        ];
    }

    private function withTier(Product $product): Product
    {
        $product->volumeTiers()->updateOrCreate(['min_quantity' => 10], ['discount_bps' => 1_000]);

        return $product;
    }
}
