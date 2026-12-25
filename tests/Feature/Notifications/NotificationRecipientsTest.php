<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\InvoiceIssuedNotification;
use App\Notifications\QuoteSubmittedNotification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->company = Company::factory()->create();
    $this->vendor = Vendor::factory()->create();
    $this->buyer = User::factory()->for($this->company)->create();
    $this->colleague = User::factory()->for($this->company)->create();
    $this->manager = User::factory()->vendorManager($this->vendor)->create();
    $this->admin = User::factory()->financeAdmin()->create();
    User::factory()->vendorManager($this->vendor)->inactive()->create();
    User::factory()->for($this->company)->inactive()->create();
    User::factory()->vendorManager()->create();
    User::factory()->create();

    $this->product = Product::factory()->for($this->vendor)->create(['stock_on_hand' => 10]);
    $this->quote = function (string $state = ''): Quote {
        $factory = Quote::factory()->for($this->company)->for($this->vendor);
        $quote = ($state === '' ? $factory : $factory->{$state}())->create(['created_by' => $this->buyer->id, 'reviewed_by' => $state === '' ? null : $this->manager->id]);
        QuoteItem::factory()->for($quote)->for($this->product)->create(['quantity' => 1]);

        return $quote;
    };

    /** Who got which event, as `[event => [user IDs]]`. */
    $this->received = fn (): array => User::query()->with('notifications')->orderBy('id')->get()
        ->flatMap(fn (User $user) => $user->notifications->map(fn ($notification): array => [$notification->type, $user->id]))
        ->mapToGroups(fn (array $pair): array => [$pair[0] => $pair[1]])
        ->toArray();
});

it('tells the vendor about a submitted quote', function (): void {
    $quote = ($this->quote)();

    $this->actingAs($this->buyer)->post("/quotes/{$quote->id}/submit");

    expect(($this->received)())->toBe(['quote.submitted' => [$this->manager->id]])
        ->and($this->manager->notifications()->sole()->data)->toMatchArray([
            'event' => 'quote.submitted',
            'entity_type' => 'quote',
            'entity_id' => $quote->id,
            'action_url' => "/quotes/{$quote->id}",
        ])->not->toHaveKey('download_url');
});

it('tells only the buyer when a quote is approved automatically', function (): void {
    $this->company->update(['auto_approve_within_credit' => true, 'credit_limit_cents' => 0]);

    $this->actingAs($this->buyer)->post('/quotes/'.($this->quote)()->id.'/submit');

    expect(($this->received)())->toBe(['quote.approved' => [$this->buyer->id]]);
});

it('tells the buyer about the vendor decision', function (): void {
    $this->actingAs($this->manager)->post('/quotes/'.($this->quote)('submitted')->id.'/approve');
    $this->actingAs($this->manager)->post('/quotes/'.($this->quote)('submitted')->id.'/reject', ['rejection_reason' => 'Out of season']);

    expect(($this->received)())->toBe(['quote.approved' => [$this->buyer->id], 'quote.rejected' => [$this->buyer->id]])
        ->and($this->buyer->notifications()->where('type', 'quote.rejected')->sole()->data['body'])->toContain('Out of season');
});

it('tells the person who ordered and the vendor about a confirmed order', function (string $path): void {
    if ($path === 'direct') {
        $order = Order::factory()->for($this->company)->for($this->vendor)->create(['placed_by' => $this->buyer->id]);
        StockReservation::factory()->for(OrderItem::factory()->for($order)->for($this->product)->create())->create();
        $this->actingAs($this->manager)->post("/orders/{$order->id}/confirm");
    } else {
        $quote = ($this->quote)('approved');
        $this->actingAs($this->buyer)->post("/quotes/{$quote->id}/convert", [], ['Idempotency-Key' => 'key']);
    }

    $invoice = Invoice::query()->sole();
    expect(($this->received)())->toEqual([
        'order.confirmed' => [$this->buyer->id, $this->manager->id],
        'invoice.issued' => [$this->buyer->id],
    ])->and($invoice->status)->toBe(InvoiceStatus::Issued)
        ->and($this->buyer->notifications()->where('type', 'invoice.issued')->sole()->data)->toMatchArray([
            'action_url' => "/invoices/{$invoice->id}",
            'download_url' => "/invoices/{$invoice->id}/download",
        ]);
})->with(['direct', 'from a quote']);

it('tells the company and finance about an overdue invoice', function (): void {
    $order = Order::factory()->for($this->company)->for($this->vendor)->confirmed()->create();
    Invoice::factory()->issued()->create(['order_id' => $order->id, 'due_at' => now()->subDay()]);
    $order->placedBy->forceFill(['is_active' => false])->save();

    $this->artisan('invoices:mark-overdue');

    expect(($this->received)())->toBe(['invoice.overdue' => [$this->buyer->id, $this->colleague->id, $this->admin->id]]);
});

it('queues every notification on its own queue with the documented limits', function (): void {
    Queue::fake();

    $this->buyer->notify(new QuoteSubmittedNotification(($this->quote)()));

    Queue::assertPushedOn('notifications', SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->tries === 3
        && $job->timeout === 30
        && $job->backoff() === [15, 60, 180]
        && $job->afterCommit === true);
});

it('formats the amount in the currency of the invoice', function (): void {
    $invoice = Invoice::factory()->issued()->create(['total_cents' => 1_234_567, 'currency' => 'EUR', 'due_at' => '2026-07-04']);

    expect((new InvoiceIssuedNotification($invoice))->toArray($this->buyer)['body'])->toBe('€12,345.67 is due by 4 Jul 2026.');
});
