<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Order;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->company = Company::factory()->create(['credit_limit_cents' => 20_000]);
    $this->vendor = Vendor::factory()->create();
    $this->buyer = User::factory()->for($this->company)->create();
    $this->manager = User::factory()->vendorManager($this->vendor)->create();
    $this->ownQuotes = Quote::factory()->for($this->company)->for($this->vendor);
    $this->numbers = fn (User $user, array $query = []): array => collect(
        $this->actingAs($user)->get(route('quotes.index', $query))->assertOk()->inertiaProps('quotes.data'),
    )->pluck('number')->sort()->values()->all();
});

it('lists what each role may see, and never drafts to vendors', function (): void {
    $this->ownQuotes->create(['number' => 'A-DRAFT']);
    $this->ownQuotes->submitted()->create(['number' => 'B-SUBMITTED']);
    Quote::factory()->for($this->vendor)->submitted()->create(['number' => 'C-OTHER-COMPANY']);
    Quote::factory()->for($this->company)->submitted()->create(['number' => 'D-OTHER-VENDOR']);

    expect(($this->numbers)($this->buyer))->toBe(['A-DRAFT', 'B-SUBMITTED', 'D-OTHER-VENDOR'])
        ->and(($this->numbers)($this->manager))->toBe(['B-SUBMITTED', 'C-OTHER-COMPANY'])
        ->and(($this->numbers)($this->manager, ['status' => 'draft']))->toBe([])
        ->and(($this->numbers)(User::factory()->financeAdmin()->create()))->toHaveCount(4);
});

it('filters by status, vendor and text', function (): void {
    $this->ownQuotes->create(['number' => 'QT-1', 'notes' => 'PO-77']);
    $this->ownQuotes->submitted()->create(['number' => 'QT-2']);
    Quote::factory()->for($this->company)->create(['number' => 'QT-3']);

    expect(($this->numbers)($this->buyer, ['status' => 'submitted']))->toBe(['QT-2'])
        ->and(($this->numbers)($this->buyer, ['vendor_id' => $this->vendor->id]))->toBe(['QT-1', 'QT-2'])
        ->and(($this->numbers)($this->buyer, ['search' => 'qt-3']))->toBe(['QT-3'])
        ->and(($this->numbers)($this->buyer, ['search' => 'po-77']))->toBe(['QT-1']);

    $this->get('/quotes?status=unknown')->assertSessionHasErrors('status');
});

it('runs the same number of queries however many quotes it lists', function (): void {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs(User::factory()->financeAdmin()->create())->get('/quotes')->assertOk();

        return count(DB::getQueryLog());
    };

    Quote::factory()->create();
    $forOne = $countQueries();
    Quote::factory()->count(5)->create();

    expect($countQueries())->toBe($forOne);
});

it('hides drafts from the vendor and quotes from other companies', function (): void {
    $draft = $this->ownQuotes->create();
    $approved = $this->ownQuotes->approved()->create();

    $this->actingAs($this->manager)->get("/quotes/{$draft->id}")->assertNotFound();
    $this->actingAs(User::factory()->create())->get("/quotes/{$approved->id}")->assertNotFound();
    $this->actingAs(User::factory()->vendorManager()->create())->get("/quotes/{$approved->id}")->assertNotFound();
});

it('offers each role the steps the status allows', function (string $state, string $user, array $expected): void {
    $quote = ($state === 'draft' ? $this->ownQuotes : $this->ownQuotes->{$state}())->create();
    QuoteItem::factory()->for($quote)->create();

    $can = $this->actingAs($this->{$user})->get("/quotes/{$quote->id}")->assertOk()->inertiaProps('can');

    expect(array_keys(array_filter($can)))->toBe($expected);
})->with([
    ['draft', 'buyer', ['update', 'delete', 'submit']],
    ['submitted', 'buyer', []],
    ['submitted', 'manager', ['approve', 'reject']],
    ['approved', 'manager', []],
    ['approved', 'buyer', ['convert']],
]);

it('warns the vendor when a quote goes over the credit limit', function (int $exposure, bool $isOverLimit): void {
    Order::factory()->for($this->company)->create(['total_cents' => $exposure]);
    $quote = $this->ownQuotes->submitted()->create();

    $this->actingAs($this->manager)->get("/quotes/{$quote->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Quotes/Show')
        ->where('credit', [
            'limit_cents' => 20_000,
            'exposure_cents' => $exposure,
            'available_cents' => 20_000 - $exposure,
            'projected_cents' => $exposure + 12_300,
            'is_over_limit' => $isOverLimit,
        ]));
})->with(['at the limit' => [7_700, false], 'one cent over' => [7_701, true]]);

it('drops the credit panel once the quote is an order or closed', function (string $state): void {
    $quote = $this->ownQuotes->{$state}()->create();

    $this->actingAs($this->buyer)->get("/quotes/{$quote->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('credit', null));
})->with(['converted', 'rejected', 'expired']);

it('shows who did what in order, without the changed values', function (): void {
    $quote = $this->ownQuotes->submitted()->create();
    AuditLog::factory()->for($quote, 'auditable')->create(['event' => 'quote.created', 'actor_id' => $this->buyer->id]);
    AuditLog::factory()->for($quote, 'auditable')->bySystem()->create(['event' => 'quote.expired']);

    $timeline = $this->actingAs($this->manager)->get("/quotes/{$quote->id}")->inertiaProps('timeline');

    expect(array_column($timeline, 'actor', 'event'))->toBe(['quote.created' => $this->buyer->name, 'quote.expired' => null])
        ->and(array_keys($timeline[0]))->toBe(['id', 'event', 'actor', 'created_at']);
});

it('shows credit and waiting quotes on the dashboard', function (): void {
    $this->ownQuotes->create();
    $this->ownQuotes->submitted()->count(2)->create();
    Order::factory()->for($this->company)->create(['total_cents' => 5_000]);

    $this->actingAs($this->buyer)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('credit', ['limit_cents' => 20_000, 'exposure_cents' => 5_000, 'available_cents' => 15_000])
        ->where('quoteCounts', ['draft' => 1, 'approved' => 0]));
    $this->actingAs($this->manager)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('credit', null)
        ->where('quoteCounts', ['submitted' => 2]));
});

it('shows finance admins the exposure of a company', function (): void {
    Order::factory()->for($this->company)->create(['total_cents' => 5_000]);

    $this->actingAs(User::factory()->financeAdmin()->create())
        ->get("/admin/companies/{$this->company->id}/edit")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('credit.exposure_cents', 5_000));
});
