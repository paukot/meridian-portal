<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\CreditExposureCalculator;

beforeEach(function (): void {
    $this->company = Company::factory()->create(['credit_limit_cents' => 100_000]);
    $this->order = fn (string $state, int $cents): Order => Order::factory()->{$state}()
        ->for($this->company)->create(['total_cents' => $cents]);
    $this->exposure = fn (): int => app(CreditExposureCalculator::class)->forCompany($this->company)->exposureCents;
});

it('counts unconfirmed orders and every unpaid invoice', function (): void {
    Order::factory()->for($this->company)->create(['total_cents' => 1]);
    Invoice::factory()->create(['order_id' => ($this->order)('confirmed', 10)->id]);
    Invoice::factory()->issued()->create(['order_id' => ($this->order)('partiallyFulfilled', 100)->id]);
    Invoice::factory()->overdue()->create(['order_id' => ($this->order)('fulfilled', 1_000)->id]);

    // Each digit is one record, so counting a confirmed order next to its invoice would show.
    expect(($this->exposure)())->toBe(1_111);
});

it('ignores settled and abandoned business and other companies', function (): void {
    Invoice::factory()->paid()->create(['order_id' => ($this->order)('fulfilled', 10)->id]);
    Invoice::factory()->void()->create(['order_id' => ($this->order)('cancelled', 100)->id]);
    ($this->order)('cancelled', 1_000);
    ($this->order)('expired', 10_000);
    Order::factory()->create();
    Invoice::factory()->issued()->create();

    expect(($this->exposure)())->toBe(0);
});

it('works out what is available', function (int $limit, ?int $available, bool $allowsTen): void {
    $this->company->update(['credit_limit_cents' => $limit]);
    Order::factory()->for($this->company)->create(['total_cents' => 90]);

    $credit = app(CreditExposureCalculator::class)->forCompany($this->company);

    expect($credit->availableCents)->toBe($available)
        ->and($credit->allows(10))->toBe($allowsTen);
})->with([
    'exactly enough' => [100, 10, true],
    'one cent short' => [99, 9, false],
    'already over' => [50, 0, false],
    'unlimited' => [0, null, true],
]);
