<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\PricingSource;
use App\Enums\ReservationStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Quote;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VolumeTier;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->company = Company::factory()->create(['credit_limit_cents' => 0]);
    $this->vendor = Vendor::factory()->create(['default_tax_rate_bps' => 2_300]);
    $this->buyer = User::factory()->for($this->company)->create();
    $this->product = Product::factory()->for($this->vendor)->create(['base_price_cents' => 1_000, 'stock_on_hand' => 10]);
    $this->payload = fn (int $quantity, Product ...$others): array => [
        'vendor_id' => $this->vendor->id,
        'notes' => 'PO-7781',
        'items' => array_map(
            fn (Product $product): array => ['product_id' => $product->id, 'quantity' => $quantity],
            [$this->product, ...array_values($others)],
        ),
    ];
    $this->actingAs($this->buyer)->withHeader('Idempotency-Key', 'key-1');
});

it('places an order at current prices and holds its stock for 30 minutes', function (): void {
    VolumeTier::factory()->for($this->product)->create(['min_quantity' => 4, 'discount_bps' => 1_000]);

    $response = $this->post('/orders', ($this->payload)(4));

    $order = Order::query()->sole();
    $response->assertRedirect("/orders/{$order->id}")->assertStatus(303)->assertSessionHas('success');
    expect($order->status)->toBe(OrderStatus::PendingConfirmation)
        ->and($order->only(['company_id', 'vendor_id', 'placed_by', 'notes', 'subtotal_cents', 'tax_cents', 'total_cents']))->toBe([
            'company_id' => $this->company->id,
            'vendor_id' => $this->vendor->id,
            'placed_by' => $this->buyer->id,
            'notes' => 'PO-7781',
            'subtotal_cents' => 3_600,
            'tax_cents' => 828,
            'total_cents' => 4_428,
        ])
        ->and($order->items()->sole()->pricing_source)->toBe(PricingSource::VolumeTier)
        ->and($order->invoice)->toBeNull()
        ->and($this->product->heldQuantity())->toBe(4)
        ->and($this->product->refresh()->stock_on_hand)->toBe(10)
        ->and(AuditLog::query()->sole()->event)->toBe('order.created');

    $hold = StockReservation::query()->sole();
    expect($hold->status)->toBe(ReservationStatus::Active)
        ->and($hold->expires_at?->equalTo(now()->addMinutes(30)))->toBeTrue();
});

it('names every short product and leaves nothing behind', function (): void {
    $second = Product::factory()->for($this->vendor)->create(['stock_on_hand' => 0]);
    $enough = Product::factory()->for($this->vendor)->create(['stock_on_hand' => 100]);
    StockReservation::factory()->committed()->for($this->product)->create(['quantity' => 5]);
    $orders = Order::query()->count();
    $lines = OrderItem::query()->count();

    $this->postJson('/orders', ($this->payload)(6, $enough, $second))
        ->assertUnprocessable()
        ->assertJson(['error' => 'insufficient_stock'])
        ->assertJsonPath('shortages', [
            ['product_id' => $this->product->id, 'sku' => $this->product->sku, 'requested' => 6, 'available' => 5],
            ['product_id' => $second->id, 'sku' => $second->sku, 'requested' => 6, 'available' => 0],
        ]);

    expect(Order::query()->count())->toBe($orders)
        ->and(OrderItem::query()->count())->toBe($lines)
        ->and(StockReservation::query()->count())->toBe(1)
        ->and(AuditLog::query()->exists())->toBeFalse()
        ->and(IdempotencyKey::query()->exists())->toBeFalse();
});

it('tells the checkout page which products are short', function (): void {
    $this->from('/checkout')->followingRedirects()->post('/orders', ($this->payload)(11))->assertInertia(fn ($page) => $page
        ->component('Checkout/Index')
        ->where('flash.shortages', [
            ['product_id' => $this->product->id, 'sku' => $this->product->sku, 'requested' => 11, 'available' => 10],
        ]));
});

it('sells units again as soon as their hold runs out, before the scheduler ran', function (int $secondsLeft, int $status): void {
    StockReservation::factory()->for($this->product)->create(['quantity' => 10, 'expires_at' => now()->addSeconds($secondsLeft)]);

    $this->postJson('/orders', ($this->payload)(10))->assertStatus($status);
})->with(['still held' => [1, 422], 'just expired' => [0, 201]]);

it('counts only the unshipped units of a partly consumed reservation', function (int $quantity, int $status): void {
    StockReservation::factory()->committed()->for($this->product)->create(['quantity' => 8, 'consumed_quantity' => 3]);

    $this->postJson('/orders', ($this->payload)($quantity))->assertStatus($status);
})->with(['the five free units' => [5, 201], 'one more' => [6, 422]]);

it('never lets a direct order go over the credit limit', function (int $limit, int $status): void {
    $this->company->update(['credit_limit_cents' => $limit]);
    Order::factory()->for($this->company)->create(['total_cents' => 5_000]);

    $this->postJson('/orders', ($this->payload)(1))->assertStatus($status);

    expect(Order::query()->count())->toBe($status === 201 ? 2 : 1);
})->with(['exactly at the limit' => [6_230, 201], 'one cent over' => [6_229, 422], 'unlimited' => [0, 201]]);

it('explains a credit refusal in cents', function (): void {
    $this->company->update(['credit_limit_cents' => 1_000]);

    $this->postJson('/orders', ($this->payload)(1))->assertJson([
        'error' => 'credit_limit_exceeded',
        'credit_limit_cents' => 1_000,
        'current_exposure_cents' => 0,
        'requested_cents' => 1_230,
        'available_credit_cents' => 1_000,
    ]);
});

it('counts auto-approved quotes that can still become orders against a direct order', function (): void {
    $this->company->update(['credit_limit_cents' => 2_000]);
    Quote::factory()->approved()->for($this->company)->create(['auto_approved' => true, 'reviewed_by' => null, 'total_cents' => 900]);

    $this->postJson('/orders', ($this->payload)(1))->assertUnprocessable()->assertJson([
        'error' => 'credit_limit_exceeded',
        'current_exposure_cents' => 900,
        'requested_cents' => 1_230,
        'available_credit_cents' => 1_100,
    ]);

    expect(Order::query()->exists())->toBeFalse();
});

it('leaves out quotes a vendor approved by hand, expired ones and those of other companies', function (): void {
    $this->company->update(['credit_limit_cents' => 2_000]);
    $auto = ['auto_approved' => true, 'reviewed_by' => null, 'total_cents' => 900];
    Quote::factory()->approved()->for($this->company)->create(['total_cents' => 900]);
    Quote::factory()->approved()->for($this->company)->create([...$auto, 'expires_at' => now()]);
    Quote::factory()->converted()->for($this->company)->create($auto);
    Quote::factory()->approved()->create($auto);

    $this->postJson('/orders', ($this->payload)(1))->assertCreated();
});

it('refuses products and vendors the buyer cannot order from', function (Closure $change, string $error): void {
    $change->call($this);

    $this->postJson('/orders', ($this->payload)(1))->assertUnprocessable()->assertJson(['error' => $error]);
    expect(Order::query()->exists())->toBeFalse();
})->with([
    'inactive vendor' => [function (): void {
        $this->vendor->update(['is_active' => false]);
    }, 'party_inactive'],
    'inactive product' => [function (): void {
        $this->product->update(['is_active' => false]);
    }, 'product_unavailable'],
    'other currency' => [function (): void {
        $this->company->update(['currency' => 'EUR']);
    }, 'currency_mismatch'],
]);

it('validates the lines', function (array $items, string $field): void {
    $this->postJson('/orders', ['vendor_id' => $this->vendor->id, 'items' => $items])->assertJsonValidationErrorFor($field);
})->with([
    'none' => [[], 'items'],
    'zero units' => [[['product_id' => 1, 'quantity' => 0]], 'items.0.quantity'],
    'the same product twice' => [[['product_id' => 1, 'quantity' => 1], ['product_id' => 1, 'quantity' => 1]], 'items.0.product_id'],
]);

it('only lets buyers check out and order', function (string $role): void {
    $this->actingAs(User::factory()->{$role}()->create());

    $this->get('/checkout')->assertForbidden();
    $this->post('/orders', ($this->payload)(1))->assertForbidden();
})->with(['vendorManager', 'financeAdmin']);

it('shows the checkout with the vendor, prices and credit', function (): void {
    $otherCurrency = Vendor::factory()->create(['currency' => 'EUR']);
    $this->company->update(['credit_limit_cents' => 10_000]);

    $this->get("/checkout?vendor_id={$this->vendor->id}")->assertInertia(fn ($page) => $page
        ->component('Checkout/Index')
        ->has('vendors', 1)
        ->where('vendor.id', $this->vendor->id)
        ->where('products.0.available', 10)
        ->where('products.0.prices.0.unit_price_cents', 1_000)
        ->where('credit.available_cents', 10_000)
        ->where('holdMinutes', 30));
    $this->get("/checkout?vendor_id={$otherCurrency->id}")->assertInertia(fn ($page) => $page->where('vendor', null)->where('products', []));
});

it('shows the credit that auto-approved quotes already use at checkout', function (): void {
    $this->company->update(['credit_limit_cents' => 2_000]);
    Quote::factory()->approved()->for($this->company)->create(['auto_approved' => true, 'reviewed_by' => null, 'total_cents' => 900]);

    $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page->where('credit.available_cents', 1_100));
});

it('skips the queries of checkout props a partial reload did not ask for', function (string $prop, string $skippedTable): void {
    $this->get("/checkout?vendor_id={$this->vendor->id}")->assertInertia(function (AssertableInertia $page) use ($prop, $skippedTable): void {
        DB::enableQueryLog();

        $page->reloadOnly($prop, fn (AssertableInertia $reload) => $reload->has($prop));

        expect(implode(' ', array_column(DB::getQueryLog(), 'query')))->not->toContain("from \"{$skippedTable}\"");
    });
})->with([
    'the credit alone' => ['credit', 'products'],
    'the products alone' => ['products', 'invoices'],
]);
