<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->manager = User::factory()->vendorManager()->create();
    $this->company = Company::factory()->create();
    $this->product = Product::factory()->for($this->manager->vendor)->create(['sku' => 'VALVE-200']);
    $this->input = [
        'company_id' => $this->company->id,
        'name' => '2026 contract',
        'valid_from' => '2026-01-01',
        'valid_until' => '2026-12-31',
        'is_active' => true,
        'items' => [['product_id' => $this->product->id, 'unit_price_cents' => 8_200]],
    ];
    $this->actingAs($this->manager);
});

it('creates a price list that covers whole days', function (): void {
    $this->post('/vendor/price-lists', $this->input)->assertSessionHasNoErrors()->assertRedirect('/vendor/price-lists');

    $priceList = PriceList::query()->sole();

    expect($priceList->vendor_id)->toBe($this->manager->vendor_id)
        ->and($priceList->company_id)->toBe($this->company->id)
        ->and($priceList->valid_from->toDateTimeString())->toBe('2026-01-01 00:00:00')
        ->and($priceList->valid_until?->toDateTimeString())->toBe('2026-12-31 23:59:59')
        ->and($priceList->items()->pluck('unit_price_cents', 'product_id')->all())->toBe([$this->product->id => 8_200])
        ->and(AuditLog::query()->orderBy('id')->pluck('event')->all())->toBe(['price_list.created', 'price_list.prices_synced']);
});

it('updates dates and prices but never the company', function (): void {
    $this->post('/vendor/price-lists', $this->input);
    $priceList = PriceList::query()->sole();
    $added = Product::factory()->for($this->manager->vendor)->create(['sku' => 'PUMP-1']);
    $input = [
        ...$this->input,
        'company_id' => Company::factory()->create()->id,
        'valid_until' => null,
        'items' => [['product_id' => $added->id, 'unit_price_cents' => 100]],
    ];

    $this->put("/vendor/price-lists/{$priceList->id}", $input)->assertSessionHasNoErrors();

    $log = AuditLog::query()->latest('id')->first();

    expect($priceList->refresh()->company_id)->toBe($this->company->id)
        ->and($priceList->valid_until)->toBeNull()
        ->and($priceList->items()->pluck('unit_price_cents', 'product_id')->all())->toBe([$added->id => 100])
        ->and($log?->old_values)->toBe(['unit_prices_cents' => ['VALVE-200' => 8_200]])
        ->and($log?->new_values)->toBe(['unit_prices_cents' => ['PUMP-1' => 100]]);

    $logCount = AuditLog::query()->count();
    $this->put("/vendor/price-lists/{$priceList->id}", $input)->assertSessionHasNoErrors();

    expect(AuditLog::query()->count())->toBe($logCount);
});

it('writes only the prices that changed or are new', function (): void {
    [$kept, $changed, $added] = Product::factory()->count(3)->for($this->manager->vendor)->create()->all();
    $items = fn (array $prices): array => array_map(
        fn (Product $product, int $cents): array => ['product_id' => $product->id, 'unit_price_cents' => $cents],
        [$kept, $changed, $added],
        $prices,
    );
    $this->post('/vendor/price-lists', [...$this->input, 'items' => array_slice($items([100, 200, 300]), 0, 2)]);
    $priceList = PriceList::query()->sole();
    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/^(insert into|update|delete from) "price_list_items"/', $query->sql) === 1) {
            $writes[] = strtok($query->sql, ' ');
        }
    });

    $this->put("/vendor/price-lists/{$priceList->id}", [...$this->input, 'items' => $items([100, 250, 300])])
        ->assertSessionHasNoErrors();

    expect($writes)->toBe(['delete', 'update', 'insert'])
        ->and($priceList->items()->pluck('unit_price_cents', 'product_id')->all())
        ->toEqual([$kept->id => 100, $changed->id => 250, $added->id => 300]);
});

it('rejects invalid price lists', function (Closure $change, string $field): void {
    $this->post('/vendor/price-lists', [...$this->input, ...$change()])->assertSessionHasErrors($field);

    expect(PriceList::query()->count())->toBe(0);
})->with([
    'company in another currency' => [fn () => ['company_id' => Company::factory()->create(['currency' => 'EUR'])->id], 'company_id'],
    'inactive company' => [fn () => ['company_id' => Company::factory()->inactive()->create()->id], 'company_id'],
    'ends before it starts' => [fn () => ['valid_until' => '2025-12-31'], 'valid_until'],
    'product of another vendor' => [fn () => ['items' => [['product_id' => Product::factory()->create()->id, 'unit_price_cents' => 1]]], 'items'],
    'free product' => [fn () => ['items' => [['product_id' => 1, 'unit_price_cents' => 0]]], 'items.0.unit_price_cents'],
    'same product twice' => [fn () => ['items' => [['product_id' => 1, 'unit_price_cents' => 5], ['product_id' => 1, 'unit_price_cents' => 6]]], 'items.0.product_id'],
]);

it('deletes a price list and keeps a record of it', function (): void {
    $item = PriceListItem::factory()->for(PriceList::factory()->for($this->manager->vendor)->state(['name' => 'Old deal']))->create();

    $this->delete("/vendor/price-lists/{$item->price_list_id}")->assertRedirect('/vendor/price-lists');

    expect(PriceList::query()->count())->toBe(0)
        ->and(PriceListItem::query()->count())->toBe(0)
        ->and(AuditLog::query()->sole()->old_values)->toMatchArray(['name' => 'Old deal']);
});

it('lists own price lists with their state', function (): void {
    $own = PriceList::factory()->for($this->manager->vendor);
    $own->create(['valid_from' => now()->subDays(1)]);
    $own->ended()->create(['valid_from' => now()->subDays(30)]);
    $own->upcoming()->create();
    $own->inactive()->create(['valid_from' => now()->subDays(60)]);
    PriceList::factory()->create();

    $this->get('/vendor/price-lists')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Vendor/PriceLists/Index')
        ->where('priceLists.data', fn ($rows): bool => $rows->pluck('state')->all() === ['upcoming', 'active', 'ended', 'inactive']));
});

it('offers only own products and matching companies', function (): void {
    Product::factory()->create();
    Company::factory()->create(['currency' => 'EUR']);

    $this->get('/vendor/price-lists/create')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Vendor/PriceLists/Form')
        ->has('products', 1)
        ->has('companies', 1)
        ->where('companies.0.id', $this->company->id));
});

it('answers 404 for lists of another vendor', function (string $method, string $path): void {
    $foreign = PriceList::factory()->create();

    $this->json($method, "/vendor/price-lists/{$foreign->id}{$path}", $this->input)->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
})->with([['GET', '/edit'], ['PUT', ''], ['DELETE', '']]);
