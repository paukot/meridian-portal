<?php

declare(strict_types=1);

use App\Contracts\DocumentNumberGenerator;
use App\Models\Company;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->company = Company::factory()->create(['credit_limit_cents' => 0]);
    $this->product = Product::factory()->create(['stock_on_hand' => 10]);
    $this->payload = [
        'vendor_id' => $this->product->vendor_id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
    ];
    $this->actingAs(User::factory()->for($this->company)->create());
    $this->placeOrder = fn (array $payload = [], string $key = 'key-1') => $this->postJson(
        '/orders', [...$this->payload, ...$payload], ['Idempotency-Key' => $key],
    );
});

it('requires a usable key', function (?string $key): void {
    $this->postJson('/orders', $this->payload, $key === null ? [] : ['Idempotency-Key' => $key])
        ->assertBadRequest()
        ->assertJson(['error' => 'missing_idempotency_key']);

    expect(Order::query()->exists())->toBeFalse();
})->with(['missing' => null, 'blank' => ' ', 'too long' => str_repeat('a', 129), 'not ASCII' => 'klucz-ż']);

it('gives a repeated JSON request the first response', function (): void {
    $first = ($this->placeOrder)([], str_repeat('a', 128))->assertCreated()->assertHeaderMissing('X-Idempotency-Replayed');
    $second = ($this->placeOrder)([], str_repeat('a', 128))->assertCreated()->assertHeader('X-Idempotency-Replayed', 'true');

    expect($second->json())->toBe($first->json())
        ->and(Order::query()->count())->toBe(1);
});

it('sends a repeated page request to the first order', function (): void {
    $this->post('/orders', $this->payload, ['Idempotency-Key' => 'key-1']);
    $order = Order::query()->sole();

    $this->post('/orders', $this->payload, ['Idempotency-Key' => 'key-1'])
        ->assertStatus(303)
        ->assertRedirect("/orders/{$order->id}")
        ->assertHeader('X-Idempotency-Replayed', 'true');
    expect(Order::query()->count())->toBe(1);
});

it('treats the same fields in another order as the same request', function (): void {
    ($this->placeOrder)();

    $this->postJson('/orders', [
        'items' => [['quantity' => 2, 'product_id' => $this->product->id]],
        'vendor_id' => $this->product->vendor_id,
    ], ['Idempotency-Key' => 'key-1'])->assertHeader('X-Idempotency-Replayed', 'true');
});

it('refuses the same key for a different request', function (): void {
    ($this->placeOrder)();

    ($this->placeOrder)(['notes' => 'changed'])->assertConflict()->assertJson(['error' => 'idempotency_payload_mismatch']);
    expect(Order::query()->count())->toBe(1);
});

it('refuses a request while the first one is still running', function (): void {
    $lock = Cache::lock("idempotency:{$this->company->id}:key-1", 60);
    $lock->get();

    ($this->placeOrder)()->assertConflict()->assertJson(['error' => 'idempotency_in_progress']);
    expect(Order::query()->exists())->toBeFalse();

    $lock->release();
    ($this->placeOrder)()->assertCreated();
});

it('lets the same key succeed after a refusal', function (): void {
    $this->product->update(['stock_on_hand' => 1]);
    ($this->placeOrder)()->assertUnprocessable();
    $this->post('/orders', $this->payload, ['Idempotency-Key' => 'key-1'])->assertSessionHas('error');
    $this->post('/orders', [], ['Idempotency-Key' => 'key-1'])->assertSessionHasErrors('items');

    $this->product->update(['stock_on_hand' => 10]);

    ($this->placeOrder)()->assertCreated()->assertHeaderMissing('X-Idempotency-Replayed');
});

it('lets the same key succeed after a crash', function (): void {
    $this->mock(DocumentNumberGenerator::class)->shouldReceive('nextOrderNumber')->andThrow(new RuntimeException('Down'));
    ($this->placeOrder)()->assertServerError();

    $this->forgetMock(DocumentNumberGenerator::class);

    ($this->placeOrder)()->assertCreated();
});

it('returns the original order when the stored response was lost', function (): void {
    $first = ($this->placeOrder)();
    IdempotencyKey::query()->delete();

    ($this->placeOrder)()->assertCreated()->assertJson(['id' => $first->json('id')]);
    IdempotencyKey::query()->delete();
    ($this->placeOrder)(['items' => [['product_id' => $this->product->id, 'quantity' => 3]]])->assertConflict();

    expect(Order::query()->count())->toBe(1);
});

it('keeps the keys of companies apart', function (): void {
    ($this->placeOrder)();

    $this->actingAs(User::factory()->create());

    ($this->placeOrder)()->assertCreated()->assertHeaderMissing('X-Idempotency-Replayed');
    expect(Order::query()->count())->toBe(2);
});

it('replays for 24 hours, then prunes the key', function (): void {
    ($this->placeOrder)();
    $this->travel(24)->hours();
    $this->travel(-1)->seconds();
    ($this->placeOrder)()->assertHeader('X-Idempotency-Replayed', 'true');
    $this->artisan('idempotency:prune')->assertSuccessful();
    expect(IdempotencyKey::query()->count())->toBe(1);

    $this->travel(1)->seconds();
    ($this->placeOrder)()->assertCreated()->assertHeaderMissing('X-Idempotency-Replayed');
    expect(IdempotencyKey::query()->sole()->expires_at->equalTo(now()->addDay()))->toBeTrue();

    $this->travel(24)->hours();
    $this->artisan('idempotency:prune')->assertSuccessful();
    expect(IdempotencyKey::query()->exists())->toBeFalse();
});

it('schedules the pruning every night', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'idempotency:prune'));

    expect($event?->expression)->toBe('0 2 * * *');
});
