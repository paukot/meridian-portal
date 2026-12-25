<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Data\ProductData;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class UpsertProductAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  int  $openingStock  Only used for a new product. Later changes go through AdjustProductStockAction.
     */
    public function execute(
        User $actor,
        Vendor $vendor,
        ProductData $data,
        ?Product $product = null,
        int $openingStock = 0,
    ): Product {
        return DB::transaction(function () use ($actor, $vendor, $data, $product, $openingStock): Product {
            $product ??= new Product([
                'vendor_id' => $vendor->id,
                'currency' => $vendor->currency,
                'stock_on_hand' => $openingStock,
            ]);

            $product->fill([
                'sku' => $data->sku,
                'name' => $data->name,
                'description' => $data->description,
                'base_price_cents' => $data->basePriceCents,
                'is_active' => $data->isActive,
            ]);

            $this->auditLogger->saveAndRecord($product, $actor);

            return $product;
        });
    }
}
