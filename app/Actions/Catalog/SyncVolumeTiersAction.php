<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\Product;
use App\Models\User;
use App\Models\VolumeTier;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class SyncVolumeTiersAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Make the product's tiers exactly the given ones. Unchanged tiers keep their ID, which quote
     * and order lines refer to.
     *
     * @param  array<int, int>  $discountsByMinQuantity  Discount in basis points, keyed by minimum quantity.
     */
    public function execute(User $actor, Product $product, array $discountsByMinQuantity): void
    {
        ksort($discountsByMinQuantity);

        DB::transaction(function () use ($actor, $product, $discountsByMinQuantity): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $previous = $this->currentTiers($product);

            if ($previous === $discountsByMinQuantity) {
                return;
            }

            $product->volumeTiers()->whereNotIn('min_quantity', array_keys($discountsByMinQuantity))->delete();

            foreach ($discountsByMinQuantity as $minQuantity => $discountBps) {
                $product->volumeTiers()->updateOrCreate(
                    ['min_quantity' => $minQuantity],
                    ['discount_bps' => $discountBps],
                );
            }

            $this->auditLogger->record(
                'product.tiers_synced',
                $product,
                $actor,
                ['tiers' => (object) $previous],
                ['tiers' => (object) $discountsByMinQuantity],
            );
        });
    }

    /**
     * @return array<int, int>
     */
    private function currentTiers(Product $product): array
    {
        return $product->volumeTiers()->orderBy('min_quantity')->get()
            ->mapWithKeys(fn (VolumeTier $tier): array => [$tier->min_quantity => $tier->discount_bps])
            ->all();
    }
}
