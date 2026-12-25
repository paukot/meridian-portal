<?php

declare(strict_types=1);

use App\Actions\Quotes\ExpireQuotesAction;
use App\Enums\QuoteStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->company = Company::factory()->create(['credit_limit_cents' => 100_000, 'auto_approve_within_credit' => true]);
    $this->vendor = Vendor::factory()->create();
    $this->buyer = User::factory()->for($this->company)->create();
    $this->manager = User::factory()->vendorManager($this->vendor)->create();
    $this->quote = function (string $state = 'definition', array $attributes = []): Quote {
        $factory = Quote::factory()->for($this->company)->for($this->vendor);
        $quote = ($state === 'definition' ? $factory : $factory->{$state}())->create($attributes);
        QuoteItem::factory()->for($quote)->create();

        return $quote;
    };
    $this->events = fn (Quote $quote): array => $quote->auditLogs()->orderBy('id')->pluck('actor_id', 'event')->all();
});

it('approves a quote at once when the company opted in and it fits the limit', function (int $limit, int $exposure): void {
    $this->company->update(['credit_limit_cents' => $limit]);
    Order::factory()->for($this->company)->create(['total_cents' => $exposure]);
    $quote = ($this->quote)();

    $this->actingAs($this->buyer)->post("/quotes/{$quote->id}/submit")->assertStatus(303)->assertSessionHas('success');

    expect($quote->refresh()->status)->toBe(QuoteStatus::Approved)
        ->and($quote->auto_approved)->toBeTrue()
        ->and($quote->reviewed_by)->toBeNull()
        ->and($quote->submitted_at?->equalTo(now()))->toBeTrue()
        ->and($quote->reviewed_at?->equalTo(now()))->toBeTrue()
        ->and($quote->expires_at?->equalTo(now()->addDays(7)))->toBeTrue()
        ->and(($this->events)($quote))->toBe(['quote.submitted' => $this->buyer->id, 'quote.auto_approved' => null]);
})->with([
    'exactly at the limit' => [20_000, 7_700],
    'unlimited credit' => [0, 5_000_000],
]);

it('sends a quote to the vendor when it cannot be approved automatically', function (array $company, int $exposure): void {
    $this->company->update($company);
    Order::factory()->for($this->company)->create(['total_cents' => $exposure]);
    $quote = ($this->quote)();

    $this->actingAs($this->buyer)->post("/quotes/{$quote->id}/submit")->assertSessionHas('success');

    expect($quote->refresh()->status)->toBe(QuoteStatus::Submitted)
        ->and($quote->auto_approved)->toBeFalse()
        ->and($quote->submitted_at?->equalTo(now()))->toBeTrue()
        ->and($quote->expires_at)->toBeNull()
        ->and(($this->events)($quote))->toBe(['quote.submitted' => $this->buyer->id]);
})->with([
    'one cent over the limit' => [['credit_limit_cents' => 20_000], 7_701],
    'the company did not opt in' => [['auto_approve_within_credit' => false], 1],
    'not opted in, unlimited credit' => [['auto_approve_within_credit' => false, 'credit_limit_cents' => 0], 1],
]);

it('leaves a draft with outdated prices to the vendor, keeping what it recorded', function (Closure $change): void {
    $quote = ($this->quote)();
    $snapshot = $quote->draftSnapshot();
    $change->call($this, $quote->items()->sole()->product);

    $this->actingAs($this->buyer)->post("/quotes/{$quote->id}/submit")->assertSessionHas('success');

    expect($quote->refresh()->status)->toBe(QuoteStatus::Submitted)
        ->and($quote->auto_approved)->toBeFalse()
        ->and($quote->draftSnapshot())->toBe($snapshot);
})->with([
    'the price went up' => [fn (Product $product) => $product->update(['base_price_cents' => 10_001])],
    'the price went down' => [fn (Product $product) => $product->update(['base_price_cents' => 9_999])],
    'the VAT rate changed' => [function (): void {
        $this->vendor->update(['default_tax_rate_bps' => 800]);
    }],
    'the product was deactivated' => [fn (Product $product) => $product->update(['is_active' => false])],
]);

it('counts approved quotes that can still become orders', function (string $state, array $attributes, QuoteStatus $expected): void {
    $this->company->update(['credit_limit_cents' => 20_000]);
    ($this->quote)($state, $attributes);
    $quote = ($this->quote)();

    $this->actingAs($this->buyer)->post("/quotes/{$quote->id}/submit");

    expect($quote->refresh()->status)->toBe($expected);
})->with([
    'approved' => ['approved', [], QuoteStatus::Submitted],
    'approved but past its validity' => ['approved', ['expires_at' => '2020-01-01'], QuoteStatus::Approved],
    'expired' => ['expired', [], QuoteStatus::Approved],
    'submitted' => ['submitted', [], QuoteStatus::Approved],
]);

it('refuses to submit an empty quote or one for a vendor that closed', function (): void {
    $empty = Quote::factory()->for($this->company)->for($this->vendor)->create();
    $quote = ($this->quote)();
    $this->actingAs($this->buyer);

    $this->postJson("/quotes/{$empty->id}/submit")->assertJsonValidationErrorFor('items');
    $this->vendor->update(['is_active' => false]);
    $this->postJson("/quotes/{$quote->id}/submit")->assertUnprocessable()->assertJson(['error' => 'party_inactive']);

    expect($quote->refresh()->status)->toBe(QuoteStatus::Draft);
});

it('lets the vendor approve, even above the credit limit', function (): void {
    $quote = ($this->quote)('submitted', ['total_cents' => 900_000]);

    $this->actingAs($this->manager)->post("/quotes/{$quote->id}/approve")->assertSessionHas('success');

    expect($quote->refresh()->status)->toBe(QuoteStatus::Approved)
        ->and($quote->auto_approved)->toBeFalse()
        ->and($quote->reviewed_by)->toBe($this->manager->id)
        ->and($quote->expires_at?->equalTo(now()->addDays(7)))->toBeTrue()
        ->and(($this->events)($quote))->toBe(['quote.approved' => $this->manager->id]);
});

it('lets the vendor reject with a reason', function (): void {
    $quote = ($this->quote)('submitted');

    $this->actingAs($this->manager)
        ->post("/quotes/{$quote->id}/reject", ['rejection_reason' => 'Minimum pallet qty is 20'])
        ->assertSessionHas('success');

    expect($quote->refresh()->status)->toBe(QuoteStatus::Rejected)
        ->and($quote->rejection_reason)->toBe('Minimum pallet qty is 20')
        ->and($quote->reviewed_by)->toBe($this->manager->id)
        ->and($quote->expires_at)->toBeNull()
        ->and(AuditLog::query()->sole()->metadata)->toBe(['reason' => 'Minimum pallet qty is 20']);
});

it('requires a reason to reject', function (?string $reason): void {
    $quote = ($this->quote)('submitted');

    $this->actingAs($this->manager)
        ->post("/quotes/{$quote->id}/reject", ['rejection_reason' => $reason])
        ->assertSessionHasErrors('rejection_reason');

    expect($quote->refresh()->status)->toBe(QuoteStatus::Submitted);
})->with(['missing' => [null], 'blank' => ['   ']]);

it('answers 409 to a step the status does not allow', function (string $state, string $user, string $step): void {
    $quote = ($this->quote)($state);
    $status = $quote->status;

    $this->actingAs($this->{$user})
        ->postJson("/quotes/{$quote->id}/{$step}", ['rejection_reason' => 'No'])
        ->assertConflict()
        ->assertJson(['error' => 'invalid_state_transition']);

    expect($quote->refresh()->status)->toBe($status)
        ->and(AuditLog::query()->count())->toBe(0);
})->with([
    'submit twice' => ['submitted', 'buyer', 'submit'],
    'submit after rejection' => ['rejected', 'buyer', 'submit'],
    'approve twice' => ['approved', 'manager', 'approve'],
    'approve after rejection' => ['rejected', 'manager', 'approve'],
    'reject after approval' => ['approved', 'manager', 'reject'],
    'approve after expiry' => ['expired', 'manager', 'approve'],
]);

it('hides reviews from other vendors and denies them to other roles', function (Closure $user, int $status): void {
    $quote = ($this->quote)('submitted');
    $this->actingAs($user->call($this));

    $this->post("/quotes/{$quote->id}/approve")->assertStatus($status);
    $this->post("/quotes/{$quote->id}/reject", ['rejection_reason' => 'No'])->assertStatus($status);

    expect($quote->refresh()->status)->toBe(QuoteStatus::Submitted);
})->with([
    'another vendor' => [fn () => User::factory()->vendorManager()->create(), 404],
    'another buyer' => [fn () => User::factory()->create(), 404],
    'the buyer' => [fn () => $this->buyer, 403],
    'a finance admin' => [fn () => User::factory()->financeAdmin()->create(), 403],
]);

it('expires approved quotes whose validity ended', function (): void {
    $due = ($this->quote)('approved', ['expires_at' => now()]);
    $valid = ($this->quote)('approved', ['expires_at' => now()->addSecond()]);
    $converted = ($this->quote)('converted', ['expires_at' => now()->subDay()]);

    $this->artisan('quotes:expire')->expectsOutputToContain('Expired 1 quotes')->assertSuccessful();

    expect($due->refresh()->status)->toBe(QuoteStatus::Expired)
        ->and($valid->refresh()->status)->toBe(QuoteStatus::Approved)
        ->and($converted->refresh()->status)->toBe(QuoteStatus::Converted)
        ->and(($this->events)($due))->toBe(['quote.expired' => null]);
});

it('can expire a single quote', function (): void {
    $first = ($this->quote)('approved', ['expires_at' => now()]);
    $second = ($this->quote)('approved', ['expires_at' => now()]);

    expect(app(ExpireQuotesAction::class)->execute($second->id))->toBe(1)
        ->and($first->refresh()->status)->toBe(QuoteStatus::Approved)
        ->and($second->refresh()->status)->toBe(QuoteStatus::Expired);
});

it('runs the expiry every minute', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->sole(fn (Event $event): bool => str_contains((string) $event->command, 'quotes:expire'));

    expect($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
