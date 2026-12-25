<?php

declare(strict_types=1);

namespace App\Enums;

use Database\Seeders\TestingScenarios\BulkImportReadyScenario;
use Database\Seeders\TestingScenarios\InvoiceReadyScenario;
use Database\Seeders\TestingScenarios\LowStockRaceScenario;
use Database\Seeders\TestingScenarios\PendingOrderExpiryScenario;
use Database\Seeders\TestingScenarios\Scenario;
use Database\Seeders\TestingScenarios\TenantIsolationScenario;
use Database\Seeders\TestingScenarios\TieredPricingScenario;

/**
 * The starting states /api/testing/seed-scenario can create (ADR-008).
 */
enum TestingScenario: string
{
    case LowStockRace = 'low_stock_race';
    case PendingOrderExpiry = 'pending_order_expiry';
    case TieredPricing = 'tiered_pricing';
    case InvoiceReady = 'invoice_ready';
    case BulkImportReady = 'bulk_import_ready';
    case TenantIsolation = 'tenant_isolation';

    public function builder(): Scenario
    {
        return app(match ($this) {
            self::LowStockRace => LowStockRaceScenario::class,
            self::PendingOrderExpiry => PendingOrderExpiryScenario::class,
            self::TieredPricing => TieredPricingScenario::class,
            self::InvoiceReady => InvoiceReadyScenario::class,
            self::BulkImportReady => BulkImportReadyScenario::class,
            self::TenantIsolation => TenantIsolationScenario::class,
        });
    }
}
