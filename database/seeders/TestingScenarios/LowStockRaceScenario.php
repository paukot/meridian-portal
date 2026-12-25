<?php

declare(strict_types=1);

namespace Database\Seeders\TestingScenarios;

/**
 * Two scarce products, so buyers can race for one of them or order both in opposite order.
 */
class LowStockRaceScenario extends Scenario
{
    public function build(array $overrides): array
    {
        $stock = $overrides['stockOnHand'] ?? 5;
        $first = $this->product('RACE-SKU-001', 'Race test coupling', 2_500, $stock);
        $second = $this->product('RACE-SKU-002', 'Race test flange', 3_000, $stock);

        return [
            'vendor_id' => $first->vendor_id,
            'product_id' => $first->id,
            'sku' => $first->sku,
            'stock_on_hand' => $stock,
            'secondary_product_id' => $second->id,
            'secondary_sku' => $second->sku,
        ];
    }
}
