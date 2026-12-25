<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VolumeTier;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

function catalogSkus(User $user, array $query = []): array
{
    return array_column(test()->actingAs($user)->get(route('catalog', $query))->assertOk()->inertiaProps('products.data'), 'sku');
}

it('sends guests to the login page', function (): void {
    $this->get('/catalog')->assertRedirect('/login');
});

it('shows buyers their own price, its source and what is left to buy', function (): void {
    $buyer = User::factory()->create();
    $product = Product::factory()->stock(10)->create(['sku' => 'VALVE-200', 'base_price_cents' => 10_000]);
    VolumeTier::factory()->for($product)->create(['min_quantity' => 10, 'discount_bps' => 1_000]);
    $order = Order::factory()->create(['vendor_id' => $product->vendor_id]);
    StockReservation::factory()->create([
        'order_item_id' => OrderItem::factory()->for($order)->for($product)->create(['quantity' => 4])->id,
    ]);

    $this->actingAs($buyer)->get('/catalog')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Catalog/Index')
        ->has('products.data', 1, fn (AssertableInertia $row) => $row
            ->where('sku', 'VALVE-200')
            ->where('available', 6)
            ->where('stock', null)
            ->where('tiers', [['min_quantity' => 10, 'discount_bps' => 1_000]])
            ->where('prices', [
                ['min_quantity' => 1, 'unit_price_cents' => 10_000, 'source' => 'base'],
                ['min_quantity' => 10, 'unit_price_cents' => 9_000, 'source' => 'volume_tier'],
            ])
            ->etc()));

    $contract = PriceList::factory()->create(['vendor_id' => $product->vendor_id, 'company_id' => $buyer->company_id]);
    PriceListItem::factory()->for($contract)->for($product)->create(['unit_price_cents' => 8_200]);

    $this->get('/catalog')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('products.data.0.prices', [['min_quantity' => 1, 'unit_price_cents' => 8_200, 'source' => 'price_list']]));
});

it('hides from buyers what they cannot order', function (): void {
    $euroVendor = Vendor::factory()->create(['currency' => 'EUR']);
    $closedVendor = Vendor::factory()->inactive()->create();
    $openVendor = Vendor::factory()->create();
    Product::factory()->for($openVendor)->create(['sku' => 'OPEN']);
    Product::factory()->for($openVendor)->inactive()->create();
    Product::factory()->for($closedVendor)->create();
    Product::factory()->for($euroVendor)->create(['currency' => 'EUR']);
    $buyer = User::factory()->for(Company::factory()->state(['currency' => 'USD']))->create();

    expect(catalogSkus($buyer))->toBe(['OPEN'])
        ->and(catalogSkus($buyer, ['vendor_id' => $euroVendor->id]))->toBe([]);

    $this->get('/catalog')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('vendors', [['id' => $openVendor->id, 'name' => $openVendor->name]]));
});

it('shows vendor managers only their own products, with stock details', function (): void {
    $product = Product::factory()->inactive()->stock(7)->create();
    $otherProduct = Product::factory()->create();
    $manager = User::factory()->vendorManager($product->vendor)->create();

    expect(catalogSkus($manager, ['vendor_id' => $otherProduct->vendor_id]))->toBe([]);

    $this->get('/catalog')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('products.data', 1)
        ->where('products.data.0.id', $product->id)
        ->where('products.data.0.stock', ['on_hand' => 7, 'held' => 0])
        ->where('products.data.0.prices', null)
        ->where('vendors', null));
});

it('shows finance admins every product', function (): void {
    Product::factory()->count(2)->create();
    Product::factory()->inactive()->create();

    expect(catalogSkus(User::factory()->financeAdmin()->create()))->toHaveCount(3);
});

it('filters by vendor, search and stock', function (): void {
    $vendor = Vendor::factory()->create();
    Product::factory()->for($vendor)->create(['sku' => 'VALVE-1']);
    Product::factory()->for($vendor)->stock(0)->create(['sku' => 'VALVE-2']);
    Product::factory()->for($vendor)->create(['sku' => 'PUMP-1', 'name' => 'Pump']);
    Product::factory()->create(['sku' => 'VALVE-3']);
    $buyer = User::factory()->create();

    expect(catalogSkus($buyer, ['vendor_id' => $vendor->id, 'search' => 'valve']))->toBe(['VALVE-1', 'VALVE-2'])
        ->and(catalogSkus($buyer, ['vendor_id' => $vendor->id, 'search' => 'valve', 'in_stock' => 1]))->toBe(['VALVE-1']);
});

it('runs the same number of queries however many products it lists', function (): void {
    $buyer = User::factory()->create();
    $countQueries = function () use ($buyer): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($buyer->fresh())->get('/catalog')->assertOk();

        return count(DB::getQueryLog());
    };

    VolumeTier::factory()->create();
    $forOne = $countQueries();
    VolumeTier::factory()->count(10)->create();

    expect($countQueries())->toBe($forOne);
});
