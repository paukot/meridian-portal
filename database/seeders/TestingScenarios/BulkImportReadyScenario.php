<?php

declare(strict_types=1);

namespace Database\Seeders\TestingScenarios;

/**
 * The products named in the CSV files of meridian-portal-e2e/test-data.
 */
class BulkImportReadyScenario extends Scenario
{
    public function build(array $overrides): array
    {
        $skus = [];

        foreach (range(1, 8) as $number) {
            $skus[] = $this->product("BULK-00{$number}", "Bulk test part {$number}", 1_000 * $number, 1_000)->sku;
        }

        return ['vendor_id' => $this->vendor()->id, 'skus' => $skus];
    }
}
