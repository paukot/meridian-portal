<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Enums\ReservationStatus;
use App\Jobs\GenerateInvoicePdfJob;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->company = Company::factory()->create(['credit_limit_cents' => 1]);
    $this->vendor = Vendor::factory()->create();
    $this->buyer = User::factory()->for($this->company)->create();
    $this->product = Product::factory()->for($this->vendor)->create(['base_price_cents' => 1_000, 'stock_on_hand' => 5]);
    $this->quote = Quote::factory()->for($this->company)->for($this->vendor)->approved()->create(['notes' => 'PO-9']);
    QuoteItem::factory()->for($this->quote)->for($this->product)->create(['quantity' => 5, 'unit_price_cents' => 2_000]);
    $this->convert = fn (string $key = 'key-1') => $this->actingAs($this->buyer)
        ->postJson("/quotes/{$this->quote->id}/convert", [], ['Idempotency-Key' => $key]);
});

it('turns an approved quote into a confirmed, invoiced order at the quoted prices', function (): void {
    Queue::fake([GenerateInvoicePdfJob::class]);
    $this->product->update(['base_price_cents' => 9_999, 'is_active' => false]);

    $this->actingAs($this->buyer)
        ->post("/quotes/{$this->quote->id}/convert", [], ['Idempotency-Key' => 'key-1'])
        ->assertRedirect('/orders/'.Order::query()->sole()->id);

    $order = Order::query()->sole();
    $totals = ['currency', 'tax_rate_bps', 'subtotal_cents', 'tax_cents', 'total_cents', 'notes', 'company_id', 'vendor_id'];
    expect($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->quote_id)->toBe($this->quote->id)
        ->and($order->confirmed_by)->toBeNull()
        ->and($order->confirmed_at?->equalTo(now()))->toBeTrue()
        ->and($order->only($totals))->toBe($this->quote->only($totals))
        ->and($order->items()->sole()->unit_price_cents)->toBe(2_000)
        ->and($order->stockReservations()->sole()->only(['quantity', 'status', 'expires_at']))
        ->toBe(['quantity' => 5, 'status' => ReservationStatus::Committed, 'expires_at' => null])
        ->and($this->quote->refresh()->status)->toBe(QuoteStatus::Converted);

    $invoice = Invoice::query()->sole();
    expect($invoice->status)->toBe(InvoiceStatus::Generating)
        ->and($invoice->order_id)->toBe($order->id)
        ->and($invoice->total_cents)->toBe($order->total_cents)
        ->and($this->quote->auditLogs()->pluck('event')->all())->toBe(['quote.converted'])
        ->and($order->auditLogs()->pluck('event')->all())->toBe(['order.created']);
    Queue::assertPushedOn('invoices', GenerateInvoicePdfJob::class);
});

it('converts a quote only once', function (): void {
    $id = ($this->convert)()->assertCreated()->json('id');

    ($this->convert)()->assertCreated()->assertJson(['id' => $id])->assertHeader('X-Idempotency-Replayed', 'true');
    ($this->convert)('another-key')->assertConflict();
    expect(Order::query()->count())->toBe(1);
});

it('refuses a quote that is not approved or no longer valid', function (array $attributes): void {
    $this->quote->update($attributes);

    ($this->convert)()->assertConflict()->assertJson(['error' => 'invalid_state_transition']);
    expect(Order::query()->exists())->toBeFalse();
})->with([
    'submitted' => [['status' => QuoteStatus::Submitted]],
    'approved, but past its validity' => [fn (): array => ['expires_at' => now()]],
]);

it('keeps the quote approved when stock is short', function (): void {
    $this->product->update(['stock_on_hand' => 4]);

    ($this->convert)()->assertUnprocessable()->assertJson(['error' => 'insufficient_stock']);

    expect($this->quote->refresh()->status)->toBe(QuoteStatus::Approved)
        ->and(Order::query()->exists())->toBeFalse()
        ->and(Invoice::query()->exists())->toBeFalse();
});

it('refuses to convert for a closed vendor', function (): void {
    $this->vendor->update(['is_active' => false]);

    ($this->convert)()->assertUnprocessable()->assertJson(['error' => 'party_inactive']);
});

it('refuses a key that already placed another order', function (): void {
    Order::factory()->for($this->company)->create(['idempotency_key' => 'key-1']);

    ($this->convert)()->assertConflict()->assertJson(['error' => 'idempotency_payload_mismatch']);
});

it('hides quotes of other companies and refuses other roles', function (): void {
    $url = "/quotes/{$this->quote->id}/convert";
    $headers = ['Idempotency-Key' => 'key-1'];

    $this->actingAs(User::factory()->create())->post($url, [], $headers)->assertNotFound();
    $this->actingAs(User::factory()->vendorManager($this->vendor)->create())->post($url, [], $headers)->assertForbidden();
});
