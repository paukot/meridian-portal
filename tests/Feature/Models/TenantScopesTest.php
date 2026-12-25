<?php

declare(strict_types=1);

use App\Models\BulkImport;
use App\Models\Company;
use App\Models\IdempotencyKey;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Shipment;
use App\Models\Vendor;

it('limits a query to one company', function (string $model): void {
    $company = Company::factory()->create();
    $own = $model::factory()->create(['company_id' => $company->id]);
    $model::factory()->create();

    expect($model::query()->forCompany($company->id)->pluck('id')->all())->toBe([$own->id]);
})->with([Quote::class, Order::class, Invoice::class, BulkImport::class, PriceList::class, IdempotencyKey::class]);

it('limits a query to one vendor', function (string $model): void {
    $vendor = Vendor::factory()->create();
    $own = $model::factory()->create(['vendor_id' => $vendor->id]);
    $model::factory()->create();

    expect($model::query()->forVendor($vendor->id)->pluck('id')->all())->toBe([$own->id]);
})->with([Quote::class, Order::class, Invoice::class, BulkImport::class, PriceList::class, Product::class, Shipment::class]);
