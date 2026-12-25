<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdjustProductStockAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Set the counted stock. The row lock keeps new orders from reserving units between the check
     * and the update.
     *
     * @throws ValidationException when open orders already hold more units than the new stock.
     */
    public function execute(User $actor, Product $product, int $newStock, string $reason): Product
    {
        return DB::transaction(function () use ($actor, $product, $newStock, $reason): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $heldQuantity = $product->heldQuantity();

            if ($newStock < $heldQuantity) {
                throw ValidationException::withMessages([
                    'stock_on_hand' => "Open orders hold {$heldQuantity} units, so stock cannot go below that.",
                ]);
            }

            $oldStock = $product->stock_on_hand;

            if ($newStock === $oldStock) {
                return $product;
            }

            $product->update(['stock_on_hand' => $newStock]);

            $this->auditLogger->record(
                'product.stock_adjusted',
                $product,
                $actor,
                ['stock_on_hand' => $oldStock],
                ['stock_on_hand' => $newStock],
                ['delta' => $newStock - $oldStock, 'reason' => $reason],
            );

            return $product;
        });
    }
}
