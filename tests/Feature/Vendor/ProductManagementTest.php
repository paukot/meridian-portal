<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\VolumeTier;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->manager = User::factory()->vendorManager()->create();
    $this->product = Product::factory()->for($this->manager->vendor)->stock(20)->create(['sku' => 'VALVE-200']);
    $this->input = [
        'sku' => 'PUMP-1',
        'name' => 'Pump',
        'description' => null,
        'base_price_cents' => 1_999,
        'is_active' => true,
        'stock_on_hand' => 5,
    ];
    $this->actingAs($this->manager);
});

it('lists only the products of the own vendor', function (): void {
    Product::factory()->create();

    $this->get('/vendor/products')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Vendor/Products/Index')
        ->has('products.data', 1)
        ->where('products.data.0.sku', 'VALVE-200')
        ->where('products.data.0.held_quantity', 0));
});

it('creates a product for the own vendor and logs it', function (): void {
    $this->manager->vendor->update(['currency' => 'PLN']);

    $this->post('/vendor/products', [...$this->input, 'sku' => ' pump-1 ', 'vendor_id' => 999, 'currency' => 'EUR'])
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('sku', 'PUMP-1')->sole();
    $log = AuditLog::query()->sole();

    expect($product->only(['vendor_id', 'currency', 'base_price_cents', 'stock_on_hand']))->toBe([
        'vendor_id' => $this->manager->vendor_id, 'currency' => 'PLN', 'base_price_cents' => 1_999, 'stock_on_hand' => 5,
    ])
        ->and($log->event)->toBe('product.created')
        ->and($log->actor_id)->toBe($this->manager->id)
        ->and($log->old_values)->toBeNull()
        ->and($log->new_values)->toMatchArray(['sku' => 'PUMP-1', 'base_price_cents' => 1_999]);
});

it('logs only the fields an update changed, and ignores stock', function (): void {
    $input = [
        ...$this->product->only(['sku', 'name', 'description', 'is_active']),
        'base_price_cents' => 9_500,
        'stock_on_hand' => 9_999,
    ];

    $this->put("/vendor/products/{$this->product->id}", $input)->assertSessionHasNoErrors();
    $this->put("/vendor/products/{$this->product->id}", $input)->assertSessionHasNoErrors();

    $log = AuditLog::query()->sole();

    expect($this->product->refresh()->stock_on_hand)->toBe(20)
        ->and($log->event)->toBe('product.updated')
        ->and($log->old_values)->toBe(['base_price_cents' => 10_000])
        ->and($log->new_values)->toBe(['base_price_cents' => 9_500]);
});

it('rejects invalid product input', function (array $input, string $field): void {
    $this->post('/vendor/products', [...$this->input, ...$input])->assertSessionHasErrors($field);

    expect(Product::query()->count())->toBe(1);
})->with([
    'SKU already used, in other case' => [['sku' => 'valve-200'], 'sku'],
    'SKU with spaces' => [['sku' => 'A B'], 'sku'],
    'no price' => [['base_price_cents' => null], 'base_price_cents'],
    'free' => [['base_price_cents' => 0], 'base_price_cents'],
    'fraction of a cent' => [['base_price_cents' => 19.5], 'base_price_cents'],
    'negative stock' => [['stock_on_hand' => -1], 'stock_on_hand'],
]);

it('lets two vendors use the same SKU', function (): void {
    Product::factory()->create(['sku' => 'PUMP-1']);

    $this->post('/vendor/products', $this->input)->assertSessionHasNoErrors();
});

it('adjusts stock down to what open orders hold, but not below', function (): void {
    $order = Order::factory()->create(['vendor_id' => $this->product->vendor_id]);
    StockReservation::factory()->committed()->create([
        'order_item_id' => OrderItem::factory()->for($order)->for($this->product)->create(['quantity' => 6])->id,
    ]);
    $url = "/vendor/products/{$this->product->id}/stock";

    $this->postJson($url, ['stock_on_hand' => 5, 'reason' => 'Count'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['stock_on_hand' => 'Open orders hold 6 units']);

    expect($this->product->refresh()->stock_on_hand)->toBe(20)->and(AuditLog::query()->count())->toBe(0);

    $this->post($url, ['stock_on_hand' => 6, 'reason' => 'Count'])->assertSessionHasNoErrors();

    $log = AuditLog::query()->sole();

    expect($this->product->refresh()->stock_on_hand)->toBe(6)
        ->and($log->event)->toBe('product.stock_adjusted')
        ->and($log->old_values)->toBe(['stock_on_hand' => 20])
        ->and($log->new_values)->toBe(['stock_on_hand' => 6])
        ->and($log->metadata)->toEqualCanonicalizing(['delta' => -14, 'reason' => 'Count']);
});

it('requires a reason to adjust stock', function (): void {
    $this->post("/vendor/products/{$this->product->id}/stock", ['stock_on_hand' => 1])->assertSessionHasErrors('reason');
});

it('replaces volume tiers and keeps the ID of unchanged ones', function (): void {
    $kept = VolumeTier::factory()->for($this->product)->create(['min_quantity' => 10, 'discount_bps' => 500]);
    VolumeTier::factory()->for($this->product)->create(['min_quantity' => 20, 'discount_bps' => 900]);
    $tiers = [['min_quantity' => 50, 'discount_bps' => 1_250], ['min_quantity' => 10, 'discount_bps' => 500]];

    $this->put("/vendor/products/{$this->product->id}/tiers", ['tiers' => $tiers])->assertSessionHasNoErrors();
    $this->put("/vendor/products/{$this->product->id}/tiers", ['tiers' => $tiers])->assertSessionHasNoErrors();

    $log = AuditLog::query()->sole();

    expect($this->product->volumeTiers()->orderBy('min_quantity')->pluck('discount_bps', 'min_quantity')->all())->toBe([10 => 500, 50 => 1_250])
        ->and($kept->fresh())->not->toBeNull()
        ->and($log->event)->toBe('product.tiers_synced')
        ->and($log->old_values)->toBe(['tiers' => [10 => 500, 20 => 900]])
        ->and($log->new_values)->toBe(['tiers' => [10 => 500, 50 => 1_250]]);

    $this->put("/vendor/products/{$this->product->id}/tiers", ['tiers' => []])->assertSessionHasNoErrors();

    expect($this->product->volumeTiers()->count())->toBe(0);
});

it('rejects invalid tiers', function (array $tiers, string $field): void {
    $this->put("/vendor/products/{$this->product->id}/tiers", ['tiers' => $tiers])->assertSessionHasErrors($field);
})->with([
    'single unit' => [[['min_quantity' => 1, 'discount_bps' => 500]], 'tiers.0.min_quantity'],
    'same quantity twice' => [[['min_quantity' => 5, 'discount_bps' => 500], ['min_quantity' => 5, 'discount_bps' => 600]], 'tiers.1.min_quantity'],
    'no discount' => [[['min_quantity' => 5, 'discount_bps' => 0]], 'tiers.0.discount_bps'],
    'free of charge' => [[['min_quantity' => 5, 'discount_bps' => 10_000]], 'tiers.0.discount_bps'],
]);

it('answers 404 for products of another vendor', function (string $method, string $path): void {
    $foreign = Product::factory()->create();

    $this->json($method, "/vendor/products/{$foreign->id}{$path}", $this->input)->assertNotFound();
})->with([['GET', '/edit'], ['PUT', ''], ['POST', '/stock'], ['PUT', '/tiers']]);

it('answers 403 for other roles, whether or not the product exists', function (string $role): void {
    $user = $role === 'buyer' ? User::factory()->create() : User::factory()->financeAdmin()->create();
    $this->actingAs($user);

    $this->get('/vendor/products')->assertForbidden();
    $this->get("/vendor/products/{$this->product->id}/edit")->assertForbidden();
    $this->get('/vendor/products/999999/edit')->assertForbidden();
    $this->post('/vendor/products', $this->input)->assertForbidden();
})->with(['buyer', 'finance_admin']);
