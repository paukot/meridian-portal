<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Data\PriceListData;
use App\Models\Company;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpsertPriceListAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @throws ValidationException when a product belongs to another vendor.
     */
    public function create(User $actor, Vendor $vendor, Company $company, PriceListData $data): PriceList
    {
        return $this->save($actor, new PriceList([
            'vendor_id' => $vendor->id,
            'company_id' => $company->id,
        ]), $data);
    }

    /**
     * The vendor and company of a price list never change.
     *
     * @throws ValidationException when a product belongs to another vendor.
     */
    public function update(User $actor, PriceList $priceList, PriceListData $data): PriceList
    {
        return $this->save($actor, $priceList, $data);
    }

    private function save(User $actor, PriceList $priceList, PriceListData $data): PriceList
    {
        return DB::transaction(function () use ($actor, $priceList, $data): PriceList {
            if ($priceList->exists) {
                $priceList = PriceList::query()->lockForUpdate()->findOrFail($priceList->id);
            }

            $this->ensureProductsBelongToVendor($priceList->vendor_id, array_keys($data->unitPrices));

            $priceList->fill([
                'name' => $data->name,
                'valid_from' => $data->validFrom,
                'valid_until' => $data->validUntil,
                'is_active' => $data->isActive,
            ]);
            $this->auditLogger->saveAndRecord($priceList, $actor);
            $this->syncItems($actor, $priceList, $data->unitPrices);

            return $priceList;
        });
    }

    /**
     * @param  list<int>  $productIds
     */
    private function ensureProductsBelongToVendor(int $vendorId, array $productIds): void
    {
        $ownProducts = Product::query()->forVendor($vendorId)->whereKey($productIds)->count();

        if ($ownProducts !== count($productIds)) {
            throw ValidationException::withMessages(['items' => 'Choose products from your own catalog.']);
        }
    }

    /**
     * @param  array<int, int>  $unitPrices
     */
    private function syncItems(User $actor, PriceList $priceList, array $unitPrices): void
    {
        $previous = $priceList->items()->get()
            ->mapWithKeys(fn (PriceListItem $item): array => [$item->product_id => $item->unit_price_cents])
            ->all();

        ksort($previous);
        ksort($unitPrices);

        if ($previous === $unitPrices) {
            return;
        }

        $priceList->items()->whereNotIn('product_id', array_keys($unitPrices))->delete();

        foreach (array_diff_assoc($unitPrices, $previous) as $productId => $unitPriceCents) {
            $priceList->items()->updateOrCreate(
                ['product_id' => $productId],
                ['unit_price_cents' => $unitPriceCents],
            );
        }

        $skus = Product::query()->whereKey(array_keys($previous + $unitPrices))->pluck('sku', 'id');
        $bySku = fn (array $prices): object => (object) collect($prices)
            ->mapWithKeys(fn (int $cents, int $productId): array => [$skus[$productId] => $cents])
            ->sortKeys()
            ->all();

        $this->auditLogger->record(
            'price_list.prices_synced',
            $priceList,
            $actor,
            ['unit_prices_cents' => $bySku($previous)],
            ['unit_prices_cents' => $bySku($unitPrices)],
        );
    }
}
