<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VolumeTier;
use Database\Seeders\BasePortalSeeder;

it('creates the same fixed accounts however often it runs', function (): void {
    $this->seed(BasePortalSeeder::class);
    $this->seed(BasePortalSeeder::class);

    expect(Vendor::query()->count())->toBe(1)
        ->and(Company::query()->count())->toBe(2)
        ->and(User::query()->orderBy('email')->pluck('email')->all())->toBe([
            'buyer-a@acme.test',
            'buyer-b@globex.test',
            'finance@meridian.test',
            'manager@apex-supply.test',
        ]);
});

it('adds a starter catalog with a contract for Acme', function (): void {
    $this->seed(BasePortalSeeder::class);
    $this->seed(BasePortalSeeder::class);

    expect(Product::query()->count())->toBe(8)
        ->and(VolumeTier::query()->count())->toBe(12)
        ->and(PriceList::query()->sole()->company->name)->toBe('Acme Industrial')
        ->and(PriceListItem::query()->count())->toBe(3);
});

it('leaves stock and prices alone when it runs again', function (): void {
    $this->seed(BasePortalSeeder::class);
    $valve = Product::query()->where('sku', 'VALVE-200')->sole();
    $valve->update(['stock_on_hand' => 3, 'base_price_cents' => 9_000]);
    $valve->volumeTiers()->delete();

    $this->seed(BasePortalSeeder::class);

    expect($valve->refresh()->stock_on_hand)->toBe(3)
        ->and($valve->base_price_cents)->toBe(9_000)
        ->and($valve->volumeTiers()->count())->toBe(0);
});
