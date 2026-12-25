<?php

declare(strict_types=1);

use App\Enums\QuoteStatus;
use App\Models\AuditLog;
use App\Models\BulkImport;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VolumeTier;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->buyer = User::factory()->create();
    $this->vendor = Vendor::factory()->create(['default_tax_rate_bps' => 2_300]);
    $this->product = Product::factory()->for($this->vendor)->create(['sku' => 'VALVE-200', 'base_price_cents' => 10_000]);
    VolumeTier::factory()->for($this->product)->create(['min_quantity' => 10, 'discount_bps' => 1_000]);
    $this->input = fn (int $quantity = 10): array => [
        'vendor_id' => $this->vendor->id,
        'notes' => 'PO-7781',
        'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
    ];
    $this->createDraft = function (): Quote {
        $this->post('/quotes', ($this->input)())->assertSessionHasNoErrors();

        return Quote::query()->sole();
    };
    $this->actingAs($this->buyer);
});

it('creates a draft with the prices and VAT rate of today', function (): void {
    $this->post('/quotes', ($this->input)())->assertRedirect(route('quotes.show', Quote::query()->sole()));

    $quote = Quote::query()->sole();

    expect($quote->only(['company_id', 'vendor_id', 'created_by', 'status', 'currency', 'notes', 'tax_rate_bps', 'subtotal_cents', 'tax_cents', 'total_cents']))->toBe([
        'company_id' => $this->buyer->company_id,
        'vendor_id' => $this->vendor->id,
        'created_by' => $this->buyer->id,
        'status' => QuoteStatus::Draft,
        'currency' => 'USD',
        'notes' => 'PO-7781',
        'tax_rate_bps' => 2_300,
        'subtotal_cents' => 90_000,
        'tax_cents' => 20_700,
        'total_cents' => 110_700,
    ])
        ->and($quote->number)->toStartWith('QT-')
        ->and($quote->items->sole()->only(['sku_snapshot', 'quantity', 'unit_price_cents', 'line_total_cents']))->toBe([
            'sku_snapshot' => 'VALVE-200', 'quantity' => 10, 'unit_price_cents' => 9_000, 'line_total_cents' => 90_000,
        ])
        ->and(AuditLog::query()->sole()->only(['event', 'actor_id']))->toBe(['event' => 'quote.created', 'actor_id' => $this->buyer->id]);
});

it('keeps its prices and VAT rate when the catalog changes, also after submission', function (): void {
    $quote = ($this->createDraft)();

    $this->product->update(['base_price_cents' => 99_999, 'name' => 'Renamed', 'is_active' => false]);
    $this->vendor->update(['default_tax_rate_bps' => 500]);
    $this->post("/quotes/{$quote->id}/submit")->assertSessionHasNoErrors();

    expect($quote->refresh()->total_cents)->toBe(110_700)
        ->and($quote->status)->toBe(QuoteStatus::Submitted)
        ->and($quote->tax_rate_bps)->toBe(2_300)
        ->and($quote->items->sole()->unit_price_cents)->toBe(9_000)
        ->and($quote->items->sole()->name_snapshot)->not->toBe('Renamed');
});

it('prices the lines again when a draft is saved, and ignores another vendor', function (): void {
    $quote = ($this->createDraft)();
    $this->product->update(['base_price_cents' => 20_000]);

    $this->put("/quotes/{$quote->id}", [...($this->input)(1), 'vendor_id' => Vendor::factory()->create()->id, 'notes' => null])
        ->assertSessionHasNoErrors()
        ->assertRedirect("/quotes/{$quote->id}");

    $log = AuditLog::query()->where('event', 'quote.updated')->sole();

    expect($quote->refresh()->total_cents)->toBe(24_600)
        ->and($quote->vendor_id)->toBe($this->vendor->id)
        ->and($quote->notes)->toBeNull()
        ->and($quote->items()->count())->toBe(1)
        ->and($log->old_values['items'][0]['quantity'])->toBe(10)
        ->and($log->new_values['items'][0]['quantity'])->toBe(1);
});

it('records nothing when a draft is saved unchanged', function (): void {
    $quote = ($this->createDraft)();

    $this->put("/quotes/{$quote->id}", ($this->input)())->assertSessionHasNoErrors();

    expect(AuditLog::query()->pluck('event')->all())->toBe(['quote.created']);
});

it('deletes a draft with its lines and keeps the history', function (): void {
    $quote = ($this->createDraft)();

    $this->delete("/quotes/{$quote->id}")->assertRedirect('/quotes');

    expect(Quote::query()->count())->toBe(0)
        ->and(QuoteItem::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'quote.deleted')->sole()->old_values)->toMatchArray(['number' => $quote->number]);
});

it('deletes a draft made from an import, which can then be converted again', function (): void {
    $quote = ($this->createDraft)();
    $import = BulkImport::factory()->for($this->buyer->company)->for($this->vendor)->create(['resulting_quote_id' => $quote->id]);

    $this->delete("/quotes/{$quote->id}")->assertRedirect('/quotes');

    expect($import->refresh()->resulting_quote_id)->toBeNull()
        ->and(Quote::query()->count())->toBe(0);
});

it('rejects invalid input', function (array $change, string $field): void {
    $this->post('/quotes', [...($this->input)(), ...$change])->assertSessionHasErrors($field);

    expect(Quote::query()->count())->toBe(0);
})->with([
    'no vendor' => [['vendor_id' => null], 'vendor_id'],
    'unknown vendor' => [['vendor_id' => 0], 'vendor_id'],
    'no products' => [['items' => []], 'items'],
    'product of nobody' => [['items' => [['product_id' => 0, 'quantity' => 1]]], 'items'],
    'zero units' => [['items' => [['product_id' => 1, 'quantity' => 0]]], 'items.0.quantity'],
    'part of a unit' => [['items' => [['product_id' => 1, 'quantity' => 1.5]]], 'items.0.quantity'],
    'same product twice' => [['items' => [['product_id' => 1, 'quantity' => 1], ['product_id' => 1, 'quantity' => 2]]], 'items.0.product_id'],
    'long notes' => [['notes' => str_repeat('a', 2_001)], 'notes'],
]);

it('refuses trades the business rules forbid', function (Closure $arrange, string $error): void {
    $arrange->call($this);

    $this->postJson('/quotes', ($this->input)())->assertUnprocessable()->assertJson(['error' => $error]);

    expect(Quote::query()->count())->toBe(0);
})->with([
    'another currency' => [fn () => $this->buyer->company->update(['currency' => 'EUR']), 'currency_mismatch'],
    'inactive company' => [fn () => $this->buyer->company->update(['is_active' => false]), 'party_inactive'],
    'inactive vendor' => [fn () => $this->vendor->update(['is_active' => false]), 'party_inactive'],
    'inactive product' => [fn () => $this->product->update(['is_active' => false]), 'product_unavailable'],
]);

it('refuses to change or delete a quote that is no longer a draft', function (string $state): void {
    $quote = Quote::factory()->{$state}()->for($this->buyer->company)->for($this->vendor)->create();

    $this->putJson("/quotes/{$quote->id}", ($this->input)())->assertConflict();
    $this->deleteJson("/quotes/{$quote->id}")->assertConflict();
    $this->get("/quotes/{$quote->id}/edit")->assertRedirect("/quotes/{$quote->id}");

    expect($quote->refresh()->total_cents)->toBe(12_300)
        ->and(AuditLog::query()->count())->toBe(0);
})->with(['submitted', 'approved', 'rejected', 'converted', 'expired']);

it('offers products and prices of the chosen vendor only', function (): void {
    Product::factory()->for($this->vendor)->inactive()->create();
    Product::factory()->create();
    $euroVendor = Vendor::factory()->create(['currency' => 'EUR']);

    $this->get("/quotes/create?vendor_id={$this->vendor->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Quotes/Create')
        ->where('vendor.default_tax_rate_bps', 2_300)
        ->has('products', 1)
        ->where('products.0.sku', 'VALVE-200')
        ->where('products.0.prices.1', ['min_quantity' => 10, 'unit_price_cents' => 9_000, 'source' => 'volume_tier']));

    $this->get("/quotes/create?vendor_id={$euroVendor->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('vendor', null)
        ->where('products', []));
});

it('opens a draft for editing even when a product left the catalog', function (): void {
    $quote = ($this->createDraft)();
    $this->product->update(['is_active' => false]);

    $this->get("/quotes/{$quote->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Quotes/Edit')
        ->where('quote.items.0.sku_snapshot', 'VALVE-200')
        ->where('products', []));
});

it('lets only buyers of the same company write', function (Closure $user, int $status): void {
    $quote = Quote::factory()->for($this->buyer->company)->for($this->vendor)->create();
    $this->actingAs($user->call($this));

    $this->put("/quotes/{$quote->id}", ($this->input)())->assertStatus($status);
    $this->get("/quotes/{$quote->id}/edit")->assertStatus($status);
    $this->post("/quotes/{$quote->id}/submit")->assertStatus($status);
    $this->delete("/quotes/{$quote->id}")->assertStatus($status);

    expect($quote->refresh()->status)->toBe(QuoteStatus::Draft);
})->with([
    'a buyer from another company' => [fn () => User::factory()->for(Company::factory())->create(), 404],
    'the vendor' => [fn () => User::factory()->vendorManager($this->vendor)->create(), 404],
    'a finance admin' => [fn () => User::factory()->financeAdmin()->create(), 403],
]);

it('does not let other roles create quotes', function (): void {
    $this->actingAs(User::factory()->vendorManager($this->vendor)->create());

    $this->get('/quotes/create')->assertForbidden();
    $this->post('/quotes', ($this->input)())->assertForbidden();
});
