<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockReservation;

/** Reserve units through an order; the state names a StockReservationFactory state, or 'active'. */
function reserve(Product $product, int $quantity, string $state, array $attributes = []): void
{
    $order = Order::factory()->create(['vendor_id' => $product->vendor_id]);
    $item = OrderItem::factory()->for($order)->for($product)->create(['quantity' => $quantity]);
    $factory = $state === 'active' ? StockReservation::factory() : StockReservation::factory()->{$state}();

    $factory->create(['order_item_id' => $item->id, ...$attributes]);
}

it('counts only units that open orders still need', function (): void {
    $product = Product::factory()->stock(100)->create();
    reserve($product, 4, 'active');
    reserve($product, 10, 'committed', ['consumed_quantity' => 3]);
    reserve($product, 20, 'consumed');
    reserve($product, 20, 'released');
    reserve($product, 20, 'expired');
    reserve($product, 20, 'active', ['expires_at' => now()->subSecond()]);

    expect($product->heldQuantity())->toBe(11)
        ->and(Product::query()->select('products.*')->withHeldQuantity()->sole()->held_quantity)->toBe(11);
});

it('treats a product as out of stock once every unit is held', function (): void {
    $product = Product::factory()->stock(5)->create();
    Product::factory()->stock(0)->create();
    reserve($product, 4, 'active');

    expect(Product::query()->inStock()->pluck('id')->all())->toBe([$product->id]);

    reserve($product, 1, 'committed');

    expect(Product::query()->inStock()->count())->toBe(0);
});

it('searches SKU and name literally, ignoring case', function (string $term, array $expected): void {
    Product::factory()->create(['sku' => 'VALVE_200', 'name' => 'Ball valve 50%']);
    Product::factory()->create(['sku' => 'VALVEX200', 'name' => 'Gate']);

    expect(Product::query()->search($term)->orderBy('sku')->pluck('sku')->all())->toEqualCanonicalizing($expected);
})->with([
    ['valve', ['VALVE_200', 'VALVEX200']],
    ['BALL', ['VALVE_200']],
    ['e_2', ['VALVE_200']],
    ['50%', ['VALVE_200']],
    ['\\', []],
]);
