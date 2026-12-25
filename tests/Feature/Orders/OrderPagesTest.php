<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->company = Company::factory()->create();
    $this->vendor = Vendor::factory()->create();
    $this->buyer = User::factory()->for($this->company)->create();
    $this->manager = User::factory()->vendorManager($this->vendor)->create();
    $this->ownOrders = Order::factory()->for($this->company)->for($this->vendor);
});

it('lists only the orders the user may see', function (): void {
    $own = $this->ownOrders->create();
    Order::factory()->create();
    $numbers = fn (User $user): array => array_column($this->actingAs($user)->get('/orders')->inertiaProps('orders.data'), 'number');

    expect($numbers($this->buyer))->toBe([$own->number])
        ->and($numbers($this->manager))->toBe([$own->number])
        ->and($numbers(User::factory()->financeAdmin()->create()))->toHaveCount(2);
});

it('filters by status and searches number and notes', function (string $query, string $expected): void {
    $this->ownOrders->create(['number' => 'ORD-1', 'notes' => 'PO-100%']);
    $this->ownOrders->confirmed()->create(['number' => 'ORD-2', 'notes' => 'PO-1000']);

    $this->actingAs($this->buyer)->get("/orders?{$query}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Orders/Index')
        ->has('orders.data', 1)
        ->where('orders.data.0.number', $expected));
})->with([['status=confirmed', 'ORD-2'], ['search=ord-1', 'ORD-1'], ['search=100%25', 'ORD-1']]);

it('shows when the stock hold of a waiting order ends', function (): void {
    $order = $this->ownOrders->create();
    StockReservation::factory()->for(OrderItem::factory()->for($order))->create(['expires_at' => now()->addMinutes(7)]);

    $this->actingAs($this->manager)->get('/orders')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('orders.data.0.hold_expires_at', now()->addMinutes(7)->toIso8601String()));
    $this->get("/orders/{$order->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('order.hold_expires_at', now()->addMinutes(7)->toIso8601String()));
});

it('loads the list with the same number of queries for one order as for many', function (): void {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/orders')->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs(User::factory()->financeAdmin()->create());
    Order::factory()->create();
    $forOne = $countQueries();
    Order::factory()->count(5)->create();

    expect($countQueries())->toBe($forOne);
});

it('shows lines, shipments, invoice and quote of an order', function (): void {
    $quote = Quote::factory()->for($this->company)->for($this->vendor)->converted()->create();
    $order = Order::factory()->fromQuote($quote)->partiallyFulfilled()->create();
    $item = OrderItem::factory()->for($order)->create(['quantity' => 5, 'fulfilled_quantity' => 2]);
    StockReservation::factory()->committed()->for($item)->create(['consumed_quantity' => 2]);
    $shipment = Shipment::factory()->for($order)->create(['vendor_id' => $this->vendor->id]);
    ShipmentItem::factory()->for($shipment)->for($item)->create(['quantity' => 2]);
    $invoice = Invoice::factory()->for($order)->create(['company_id' => $this->company->id, 'vendor_id' => $this->vendor->id]);

    $this->actingAs($this->buyer)->get("/orders/{$order->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Orders/Show')
        ->where('order.quote.number', $quote->number)
        ->where('order.items.0.fulfilled_quantity', 2)
        ->where('order.items.0.reservation_status', 'committed')
        ->where('order.shipments.0.items', [['sku' => $item->sku_snapshot, 'quantity' => 2]])
        ->where('order.invoice.invoice_number', $invoice->invoice_number)
        ->where('order.hold_expires_at', null));
    $this->get("/quotes/{$quote->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('quote.order', ['id' => $order->id, 'number' => $order->number]));
});

it('offers each role the steps the status allows', function (string $state, ?string $invoice, string $user, array $expected): void {
    $order = ($state === 'pending' ? $this->ownOrders : $this->ownOrders->{$state}())->create();

    if ($invoice !== null) {
        Invoice::factory()->for($order)->{$invoice}()->create(['company_id' => $this->company->id, 'vendor_id' => $this->vendor->id]);
    }

    $can = $this->actingAs($this->{$user})->get("/orders/{$order->id}")->assertOk()->inertiaProps('can');

    expect(array_keys(array_filter($can)))->toBe($expected);
})->with([
    ['pending', null, 'manager', ['confirm', 'cancel']],
    ['pending', null, 'buyer', ['cancel']],
    ['confirmed', 'issued', 'manager', ['ship', 'cancel']],
    ['confirmed', 'paid', 'manager', ['ship']],
    ['confirmed', 'void', 'manager', ['cancel']],
    ['partiallyFulfilled', 'issued', 'manager', ['ship']],
    ['partiallyFulfilled', 'issued', 'buyer', []],
    ['fulfilled', 'issued', 'manager', []],
]);

it('hides orders of other companies and vendors', function (): void {
    $order = $this->ownOrders->create();

    $this->actingAs(User::factory()->create())->get("/orders/{$order->id}")->assertNotFound();
    $this->actingAs(User::factory()->vendorManager()->create())->get("/orders/{$order->id}")->assertNotFound();
});

it('puts orders that need work on the dashboard', function (): void {
    $later = $this->ownOrders->create();
    $sooner = $this->ownOrders->create();
    StockReservation::factory()->for(OrderItem::factory()->for($later))->create(['expires_at' => now()->addMinutes(20)]);
    StockReservation::factory()->for(OrderItem::factory()->for($sooner))->create(['expires_at' => now()->addMinutes(5)]);
    $this->ownOrders->confirmed()->create();
    Order::factory()->create();
    $counts = ['pending_confirmation' => 2, 'confirmed' => 1, 'partially_fulfilled' => 0];

    $this->actingAs($this->manager)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('orderCounts', $counts)
        ->where('awaitingOrders.0.number', $sooner->number)
        ->has('awaitingOrders', 2));
    $this->actingAs($this->buyer)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('orderCounts', $counts)
        ->where('awaitingOrders', null)
        ->where('lowStock', null));
});

it('lists products with at most 10 available units as low on stock', function (): void {
    $products = Product::factory()->for($this->vendor);
    $products->create(['sku' => 'A-ELEVEN', 'stock_on_hand' => 11]);
    $products->create(['sku' => 'B-TEN', 'stock_on_hand' => 10]);
    $products->create(['sku' => 'C-OFF', 'stock_on_hand' => 0, 'is_active' => false]);
    $held = $products->create(['sku' => 'D-HELD', 'stock_on_hand' => 12]);
    StockReservation::factory()->committed()->for(OrderItem::factory()->for($held)->state(['quantity' => 5]))->create();

    expect(array_column($this->actingAs($this->manager)->get('/dashboard')->inertiaProps('lowStock'), 'available', 'sku'))
        ->toBe(['B-TEN' => 10, 'D-HELD' => 7]);
});

it('skips the queries of props a partial reload did not ask for', function (string $prop, string $skippedTable): void {
    $order = $this->ownOrders->create();

    $this->actingAs($this->buyer)->get("/orders/{$order->id}")->assertInertia(function (AssertableInertia $page) use ($prop, $skippedTable): void {
        DB::enableQueryLog();

        $page->reloadOnly($prop, fn (AssertableInertia $reload) => $reload->has($prop));

        expect(implode(' ', array_column(DB::getQueryLog(), 'query')))->not->toContain("from \"{$skippedTable}\"");
    });
})->with([
    'the timeline alone' => ['timeline', 'shipments'],
    'the order alone' => ['order', 'audit_logs'],
]);
