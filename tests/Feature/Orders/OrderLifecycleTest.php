<?php

declare(strict_types=1);

use App\Actions\Inventory\ReleaseExpiredReservationsAction;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Jobs\GenerateInvoicePdfJob;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CreditExposureCalculator;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->company = Company::factory()->create();
    $this->vendor = Vendor::factory()->create();
    $this->buyer = User::factory()->for($this->company)->create();
    $this->manager = User::factory()->vendorManager($this->vendor)->create();
    $this->product = Product::factory()->for($this->vendor)->create(['stock_on_hand' => 10]);

    /** An order of 4 units with its reservation, by default waiting with a fresh hold. */
    $this->order = function (string $state = 'pending', array $reservation = []): Order {
        $factory = Order::factory()->for($this->company)->for($this->vendor);
        $order = ($state === 'pending' ? $factory : $factory->{$state}())->create();
        $item = OrderItem::factory()->for($order)->for($this->product)->create(['quantity' => 4]);
        $hold = StockReservation::factory()->for($item);
        ($state === 'pending' ? $hold : $hold->committed())->create($reservation);

        return $order;
    };
});

it('confirms an order, keeps its stock and creates the invoice', function (): void {
    Queue::fake([GenerateInvoicePdfJob::class]);
    $order = ($this->order)();
    $exposure = fn (): int => app(CreditExposureCalculator::class)->forCompany($this->company)->exposureCents;
    $before = $exposure();

    $this->actingAs($this->manager)->post("/orders/{$order->id}/confirm")->assertStatus(303)->assertSessionHas('success');

    expect($order->refresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($order->confirmed_by)->toBe($this->manager->id)
        ->and($order->confirmed_at?->equalTo(now()))->toBeTrue()
        ->and($order->stockReservations()->sole()->only(['status', 'expires_at']))->toBe(['status' => ReservationStatus::Committed, 'expires_at' => null])
        ->and($order->invoice?->status)->toBe(InvoiceStatus::Generating)
        ->and($exposure())->toBe($before)
        ->and(AuditLog::query()->orderBy('id')->pluck('actor_id', 'event')->all())
        ->toBe(['invoice.created' => $this->manager->id, 'order.confirmed' => $this->manager->id]);
    Queue::assertPushedOn('invoices', GenerateInvoicePdfJob::class, fn (GenerateInvoicePdfJob $job): bool => $job->invoice->is($order->invoice));
});

it('refuses to confirm once the hold ran out or the order moved on', function (string $state, array $reservation): void {
    $order = ($this->order)($state, $reservation);

    $this->actingAs($this->manager)->postJson("/orders/{$order->id}/confirm")->assertConflict();

    expect(Invoice::query()->exists())->toBeFalse()
        ->and($order->refresh()->status)->toBe($order->status);
})->with([
    'hold ran out this second' => ['pending', fn (): array => ['expires_at' => now()]],
    'already confirmed' => ['confirmed', []],
    'cancelled' => ['cancelled', []],
]);

it('expires unconfirmed orders and gives the units back', function (): void {
    $due = ($this->order)('pending', ['expires_at' => now()]);
    $waiting = ($this->order)('pending', ['expires_at' => now()->addSecond()]);
    $confirmed = ($this->order)('confirmed');

    $this->artisan('reservations:expire')->assertSuccessful();

    expect($due->refresh()->status)->toBe(OrderStatus::Expired)
        ->and($due->expired_at?->equalTo(now()))->toBeTrue()
        ->and($due->stockReservations()->sole()->status)->toBe(ReservationStatus::Expired)
        ->and($waiting->refresh()->status)->toBe(OrderStatus::PendingConfirmation)
        ->and($confirmed->refresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($this->product->heldQuantity())->toBe(8)
        ->and(AuditLog::query()->sole()->only(['event', 'actor_id', 'auditable_id']))
        ->toBe(['event' => 'order.reservation_expired', 'actor_id' => null, 'auditable_id' => $due->id]);
});

it('can expire the holds of one order or product only', function (): void {
    $first = ($this->order)('pending', ['expires_at' => now()]);
    $second = ($this->order)('pending', ['expires_at' => now()]);
    $other = StockReservation::factory()->create(['expires_at' => now()]);
    $action = app(ReleaseExpiredReservationsAction::class);

    $byOrder = $action->execute(orderId: $first->id);
    $byProduct = $action->execute(productId: $this->product->id);

    expect([$byOrder->orders, $byOrder->reservations, $byProduct->orders])->toBe([1, 1, 1])
        ->and($second->refresh()->status)->toBe(OrderStatus::Expired)
        ->and($other->refresh()->status)->toBe(ReservationStatus::Active);
});

it('schedules the expiry every minute', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'reservations:expire'));

    expect($event?->expression)->toBe('* * * * *');
});

it('cancels an order before shipping, frees the stock and voids the invoice', function (string $state, string $actor, InvoiceStatus $invoiceStatus): void {
    $order = ($this->order)($state);
    $invoice = Invoice::factory()->for($order)->create([
        'company_id' => $order->company_id, 'vendor_id' => $order->vendor_id, 'status' => $invoiceStatus,
    ]);

    $this->actingAs($this->{$actor})
        ->post("/orders/{$order->id}/cancel", ['cancellation_reason' => 'Wrong size'])
        ->assertStatus(303)->assertSessionHas('success');

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->cancellation_reason)->toBe('Wrong size')
        ->and($order->cancelled_at?->equalTo(now()))->toBeTrue()
        ->and($order->stockReservations()->sole()->status)->toBe(ReservationStatus::Released)
        ->and($this->product->heldQuantity())->toBe(0)
        ->and($invoice->refresh()->status)->toBe(InvoiceStatus::Void)
        ->and($invoice->void_reason)->toBe('Order cancelled')
        ->and(AuditLog::query()->pluck('event')->sort()->values()->all())->toBe(['invoice.voided', 'order.cancelled']);
})->with([
    'by the buyer' => ['confirmed', 'buyer', InvoiceStatus::Generating],
    'by the vendor' => ['confirmed', 'manager', InvoiceStatus::Overdue],
]);

it('cancels a waiting order without a reason', function (): void {
    $order = ($this->order)();

    $this->actingAs($this->buyer)->post("/orders/{$order->id}/cancel")->assertSessionHas('success');

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($this->product->heldQuantity())->toBe(0);
});

it('refuses to cancel after a shipment, a payment or the end of the order', function (string $state, ?string $invoice): void {
    $order = ($this->order)($state);

    if ($invoice !== null) {
        Invoice::factory()->for($order)->{$invoice}()->create(['company_id' => $order->company_id, 'vendor_id' => $order->vendor_id]);
    }

    $this->actingAs($this->buyer)->postJson("/orders/{$order->id}/cancel")->assertConflict();

    expect($order->stockReservations()->sole()->status)->toBe(ReservationStatus::Committed)
        ->and($order->refresh()->status)->not->toBe(OrderStatus::Cancelled);
})->with([
    'partly shipped' => ['partiallyFulfilled', 'issued'],
    'paid' => ['confirmed', 'paid'],
    'expired' => ['expired', null],
]);

it('ships in parts and keeps the stock exact', function (): void {
    $order = ($this->order)('confirmed');
    $item = $order->items()->sole();
    $ship = fn (int $quantity) => $this->actingAs($this->manager)->post("/orders/{$order->id}/shipments", [
        'items' => [['order_item_id' => $item->id, 'quantity' => $quantity]],
        'carrier' => 'DHL', 'tracking_number' => 'JD01', 'notes' => 'Dock 4',
    ]);
    $state = fn (): array => [
        $order->refresh()->status,
        $item->refresh()->fulfilled_quantity,
        $this->product->refresh()->stock_on_hand,
        $this->product->stock_on_hand - $this->product->heldQuantity(),
        $order->stockReservations()->sole()->status,
    ];

    $ship(1)->assertStatus(303)->assertSessionHas('success');
    expect($state())->toBe([OrderStatus::PartiallyFulfilled, 1, 9, 6, ReservationStatus::Committed]);

    $ship(1)->assertSessionHas('success');
    expect($state())->toBe([OrderStatus::PartiallyFulfilled, 2, 8, 6, ReservationStatus::Committed])
        ->and($order->fulfilled_at)->toBeNull();

    $ship(2)->assertSessionHas('success');
    expect($state())->toBe([OrderStatus::Fulfilled, 4, 6, 6, ReservationStatus::Consumed])
        ->and($order->fulfilled_at?->equalTo(now()))->toBeTrue()
        ->and(Shipment::query()->with('items')->get()->flatMap->items->pluck('quantity')->all())->toBe([1, 1, 2])
        ->and(Shipment::query()->first()?->only(['carrier', 'tracking_number', 'notes', 'shipped_by', 'vendor_id']))->toBe([
            'carrier' => 'DHL', 'tracking_number' => 'JD01', 'notes' => 'Dock 4',
            'shipped_by' => $this->manager->id, 'vendor_id' => $this->vendor->id,
        ])
        ->and(AuditLog::query()->pluck('event')->countBy()->all())->toBe(['shipment.created' => 3, 'order.status_changed' => 2]);

    $ship(1)->assertSessionHas('error');
});

it('completes an order only when every product is shipped', function (): void {
    $order = ($this->order)('confirmed');
    $second = OrderItem::factory()->for($order)->create();
    StockReservation::factory()->committed()->for($second)->create();
    $untouched = $second->product->stock_on_hand;

    $this->actingAs($this->manager)->post("/orders/{$order->id}/shipments", [
        'items' => [['order_item_id' => $order->items()->orderBy('id')->firstOrFail()->id, 'quantity' => 4]],
    ]);

    expect($order->refresh()->status)->toBe(OrderStatus::PartiallyFulfilled)
        ->and($second->product->refresh()->stock_on_hand)->toBe($untouched);
});

it('refuses shipments of too many units or foreign lines', function (Closure $item): void {
    $order = ($this->order)('confirmed');

    $this->actingAs($this->manager)
        ->postJson("/orders/{$order->id}/shipments", ['items' => [$item->call($this, $order)]])
        ->assertJsonValidationErrorFor('items');

    expect(Shipment::query()->exists())->toBeFalse()
        ->and($this->product->refresh()->stock_on_hand)->toBe(10);
})->with([
    'too many' => [fn (Order $order): array => ['order_item_id' => $order->items()->sole()->id, 'quantity' => 5]],
    'line of another order' => [fn (): array => ['order_item_id' => OrderItem::factory()->create()->id, 'quantity' => 1]],
]);

it('refuses to ship unconfirmed orders and orders with a void invoice', function (string $state, bool $isVoid): void {
    $order = ($this->order)($state);

    if ($isVoid) {
        Invoice::factory()->for($order)->void()->create(['company_id' => $order->company_id, 'vendor_id' => $order->vendor_id]);
    }

    $this->actingAs($this->manager)->postJson("/orders/{$order->id}/shipments", [
        'items' => [['order_item_id' => $order->items()->sole()->id, 'quantity' => 1]],
    ])->assertConflict();
})->with(['unconfirmed' => ['pending', false], 'void invoice' => ['confirmed', true]]);

it('hides orders of other tenants and refuses the wrong role', function (string $step, array $refused): void {
    $url = '/orders/'.($this->order)()->id."/{$step}";

    $this->actingAs(User::factory()->create())->post($url)->assertNotFound();
    $this->actingAs(User::factory()->vendorManager()->create())->post($url)->assertNotFound();

    foreach ($refused as $role) {
        $user = $role === 'buyer' ? $this->buyer : User::factory()->financeAdmin()->create();
        $this->actingAs($user)->post($url)->assertForbidden();
    }
})->with([['confirm', ['buyer', 'admin']], ['shipments', ['buyer', 'admin']], ['cancel', ['admin']]]);

it('frees the unshipped units when the invoice of a partly shipped order is voided', function (): void {
    $order = ($this->order)('partiallyFulfilled', ['consumed_quantity' => 1]);
    $invoice = Invoice::factory()->for($order)->issued()->create(['company_id' => $order->company_id, 'vendor_id' => $order->vendor_id]);

    $this->actingAs($this->manager)->post("/invoices/{$invoice->id}/void", ['void_reason' => 'Rest discontinued'])->assertSessionHas('success');

    expect($order->stockReservations()->sole()->only(['status', 'consumed_quantity']))
        ->toBe(['status' => ReservationStatus::Released, 'consumed_quantity' => 1])
        ->and($this->product->heldQuantity())->toBe(0)
        ->and($order->refresh()->status)->toBe(OrderStatus::PartiallyFulfilled);
});

it('keeps the stock of an unshipped order whose invoice is voided, and can still cancel it', function (): void {
    $order = ($this->order)('confirmed');
    $invoice = Invoice::factory()->for($order)->issued()->create(['company_id' => $order->company_id, 'vendor_id' => $order->vendor_id]);

    $this->actingAs($this->manager)->post("/invoices/{$invoice->id}/void", ['void_reason' => 'Wrong VAT rate'])->assertSessionHas('success');

    expect($this->product->heldQuantity())->toBe(4);

    $this->actingAs($this->buyer)->post("/orders/{$order->id}/cancel")->assertSessionHas('success');

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($this->product->heldQuantity())->toBe(0)
        ->and($invoice->auditLogs()->pluck('event')->all())->toBe(['invoice.voided']);
});
