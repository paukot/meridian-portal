<?php

declare(strict_types=1);

namespace Database\Seeders\TestingScenarios;

use App\Enums\DemoPersona;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\Concerns\RunsJobsInline;

/**
 * One deterministic starting state for the E2E suite, added on top of BasePortalSeeder. Scenarios can
 * be combined, so each uses its own SKUs.
 *
 * Runs in images built without dev dependencies, so it must not use factories or fake().
 */
abstract class Scenario
{
    use RunsJobsInline;

    /**
     * @param  array{stockOnHand?: int}  $overrides
     * @return array<string, int|string|list<string>> The IDs, numbers and SKUs a spec needs.
     */
    abstract public function build(array $overrides): array;

    protected function vendor(): Vendor
    {
        return Vendor::query()->where('slug', 'apex-supply')->sole();
    }

    protected function user(DemoPersona $persona): User
    {
        return User::query()->where('email', $persona->email())->sole();
    }

    protected function product(string $sku, string $name, int $priceCents, int $stock): Product
    {
        $vendor = $this->vendor();

        return Product::query()->updateOrCreate(['vendor_id' => $vendor->id, 'sku' => $sku], [
            'name' => $name,
            'description' => null,
            'base_price_cents' => $priceCents,
            'currency' => $vendor->currency,
            'stock_on_hand' => $stock,
            'is_active' => true,
        ]);
    }
}
