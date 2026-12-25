<?php

declare(strict_types=1);

use App\Actions\Orders\PlaceDirectOrderAction;
use App\Data\RequestedLinesData;
use App\Enums\DemoPersona;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PricingSource;
use App\Enums\QuoteStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use App\Services\PricingResolver;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config(['testing.secret' => 'pest-secret']);
    $this->withHeader('X-Testing-Secret', 'pest-secret');
});

function seedScenario(string $scenario, array $overrides = []): TestResponse
{
    test()->postJson('/api/testing/reset')->assertOk();

    return test()->postJson('/api/testing/seed-scenario', ['scenario' => $scenario, 'overrides' => $overrides])->assertCreated();
}

function persona(DemoPersona $persona): User
{
    return User::query()->where('email', $persona->email())->sole();
}

it('refuses every endpoint without the right secret', function (string $endpoint): void {
    $this->postJson("/api/testing/{$endpoint}", [], ['X-Testing-Secret' => 'wrong'])->assertForbidden();
    $this->flushHeaders()->postJson("/api/testing/{$endpoint}")->assertForbidden();
})->with(['reset', 'seed-scenario', 'expire-reservations', 'expire-quotes']);

it('refuses an empty secret when none is configured', function (?string $secret): void {
    config(['testing.secret' => $secret]);

    $this->postJson('/api/testing/reset', [], ['X-Testing-Secret' => ''])->assertForbidden();
})->with([null, '']);

it('answers 404 outside the testing environment even if the routes were cached there', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    $this->postJson('/api/testing/reset')->assertNotFound();
});

it('registers no testing routes in other environments', function (string $environment): void {
    $result = Process::path(base_path())
        ->env(['APP_ENV' => $environment, 'APP_DEMO_MODE' => 'true', 'TESTING_SECRET' => 'pest-secret'])
        ->run([PHP_BINARY, 'artisan', 'route:list', '--json']);

    expect($result->successful())->toBeTrue()
        ->and($result->output())->toContain('demo-login')
        ->and($result->output())->not->toContain('testing');
})->with(['production', 'staging', 'local']);

it('resets data, files and numbering to the seeded state', function (): void {
    $scenario = seedScenario('tenant_isolation');
    $this->actingAs(User::factory()->financeAdmin()->create());
    Storage::disk('local')->assertExists("invoices/1/{$scenario->json('invoice_number')}.pdf");
    Storage::disk('local')->put('bulk-imports/1/old.csv', 'sku,quantity');

    $this->postJson('/api/testing/reset')->assertExactJson(['status' => 'reset_complete']);

    expect(User::query()->orderBy('id')->pluck('email')->all())->toBe([
        'buyer-a@acme.test', 'buyer-b@globex.test', 'manager@apex-supply.test', 'finance@meridian.test',
    ])
        ->and(Company::query()->orderBy('id')->pluck('id')->all())->toBe([1, 2])
        ->and(Quote::query()->count() + Order::query()->count() + Invoice::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    expect(seedScenario('invoice_ready')->json('quote_number'))->toEndWith('-000001');
});

it('seeds scarce products with the requested stock', function (): void {
    seedScenario('low_stock_race')->assertJson(['vendor_id' => 1, 'sku' => 'RACE-SKU-001', 'stock_on_hand' => 5]);

    $response = seedScenario('low_stock_race', ['stockOnHand' => 10])
        ->assertJson(['stock_on_hand' => 10, 'secondary_sku' => 'RACE-SKU-002']);

    expect(Product::query()->whereKey([$response->json('product_id'), $response->json('secondary_product_id')])->pluck('stock_on_hand')->all())
        ->toBe([10, 10]);
});

it('seeds an order whose hold can be expired at once', function (): void {
    $scenario = seedScenario('pending_order_expiry')
        ->assertJson(['sku' => 'HOLD-SKU-001', 'stock_on_hand' => 5, 'reserved_quantity' => 4]);
    $order = Order::query()->findOrFail($scenario->json('order_id'));

    expect($order->status)->toBe(OrderStatus::PendingConfirmation)
        ->and($order->number)->toBe($scenario->json('order_number'));

    $this->postJson('/api/testing/expire-reservations')
        ->assertExactJson(['expired_reservations' => 1, 'expired_orders' => 1]);

    expect($order->refresh()->status)->toBe(OrderStatus::Expired);
});

it('expires only the holds that match the filter, and all holds of such an order', function (string $filter): void {
    $this->postJson('/api/testing/reset');
    $place = fn (array $skus): Order => app(PlaceDirectOrderAction::class)->execute(
        persona(DemoPersona::BuyerA),
        Company::query()->findOrFail(1),
        Vendor::query()->findOrFail(1),
        new RequestedLinesData(Product::query()->whereIn('sku', $skus)->pluck('id')->mapWithKeys(fn (int $id): array => [$id => 1])->all(), null),
        implode($skus),
    );
    $matching = $place(['VALVE-200', 'VALVE-400']);
    $other = $place(['GASKET-050']);
    $value = ['order_id' => $matching->id, 'product_id' => Product::query()->where('sku', 'VALVE-200')->value('id')][$filter];

    $this->postJson('/api/testing/expire-reservations', [$filter => $value])
        ->assertExactJson(['expired_reservations' => 2, 'expired_orders' => 1]);

    expect($matching->refresh()->status)->toBe(OrderStatus::Expired)
        ->and($other->refresh()->status)->toBe(OrderStatus::PendingConfirmation);
})->with(['order_id', 'product_id']);

it('seeds a contract price that beats the volume tier', function (): void {
    $scenario = seedScenario('tiered_pricing')
        ->assertJson(['contract_sku' => 'TIER-SKU-001', 'tier_only_sku' => 'TIER-SKU-002']);
    $price = function (int $companyId, string $key, int $quantity) use ($scenario): array {
        $resolved = app(PricingResolver::class)->resolve(
            Company::query()->findOrFail($companyId),
            Product::query()->findOrFail($scenario->json($key)),
            $quantity,
        );

        return [$resolved->unitPriceCents, $resolved->source];
    };

    expect($price(1, 'contract_product_id', 10))->toBe([8_200, PricingSource::PriceList])
        ->and($price(2, 'contract_product_id', 9))->toBe([10_000, PricingSource::Base])
        ->and($price(2, 'contract_product_id', 10))->toBe([9_000, PricingSource::VolumeTier])
        ->and($price(1, 'tier_only_product_id', 10))->toBe([9_000, PricingSource::VolumeTier]);
});

it('seeds an approved quote the buyer can convert into an invoiced order', function (): void {
    $scenario = seedScenario('invoice_ready')
        ->assertJson(['vendor_tax_id' => 'US-APEX-0001', 'company_tax_id' => 'US-ACME-0001']);

    $this->actingAs(persona(DemoPersona::BuyerA))
        ->post("/quotes/{$scenario->json('quote_id')}/convert", [], ['Idempotency-Key' => 'invoice-ready'])
        ->assertRedirect();

    expect(Invoice::query()->sole())
        ->status->toBe(InvoiceStatus::Issued)
        ->total_cents->toBe($scenario->json('expected_total_cents'));
});

it('expires approved quotes at once', function (): void {
    $scenario = seedScenario('tenant_isolation');
    $kept = Quote::query()->findOrFail($scenario->json('approved_quote_id'));

    $this->postJson('/api/testing/expire-quotes', ['quote_id' => $scenario->json('draft_quote_id')])
        ->assertExactJson(['expired_quotes' => 0]);
    expect($kept->refresh()->status)->toBe(QuoteStatus::Approved);

    $this->postJson('/api/testing/expire-quotes')->assertExactJson(['expired_quotes' => 1]);
    expect($kept->refresh()->status)->toBe(QuoteStatus::Expired);
});

it('seeds the products the import files name', function (): void {
    seedScenario('bulk_import_ready')->assertExactJson([
        'vendor_id' => 1,
        'skus' => ['BULK-001', 'BULK-002', 'BULK-003', 'BULK-004', 'BULK-005', 'BULK-006', 'BULK-007', 'BULK-008'],
    ]);
});

it('seeds documents only company A can open', function (): void {
    $scenario = seedScenario('tenant_isolation');
    $urls = [
        "/quotes/{$scenario->json('draft_quote_id')}",
        "/quotes/{$scenario->json('approved_quote_id')}",
        "/orders/{$scenario->json('order_id')}",
        "/invoices/{$scenario->json('invoice_id')}",
        "/invoices/{$scenario->json('invoice_id')}/download",
    ];

    foreach ($urls as $url) {
        // Each buyer needs an own session: one that holds the other's password hash is signed out.
        $this->flushSession()->actingAs(persona(DemoPersona::BuyerA))->get($url)->assertOk();
        $this->flushSession()->actingAs(persona(DemoPersona::BuyerB))->get($url)->assertNotFound();
    }
});

it('seeds the same scenario twice and different ones together', function (): void {
    $this->postJson('/api/testing/reset');

    foreach (['low_stock_race', 'pending_order_expiry', 'tiered_pricing', 'invoice_ready', 'bulk_import_ready', 'tenant_isolation', 'tiered_pricing', 'low_stock_race'] as $scenario) {
        $this->postJson('/api/testing/seed-scenario', ['scenario' => $scenario])->assertCreated();
    }
});

it('rejects unknown scenarios and overrides', function (array $payload, string $field): void {
    $this->postJson('/api/testing/seed-scenario', $payload)->assertUnprocessable()->assertJsonValidationErrorFor($field);
})->with([
    'no scenario' => [[], 'scenario'],
    'unknown scenario' => [['scenario' => 'nope'], 'scenario'],
    'unknown override' => [['scenario' => 'low_stock_race', 'overrides' => ['stock' => 5]], 'overrides'],
    'override of another scenario' => [['scenario' => 'invoice_ready', 'overrides' => ['stockOnHand' => 5]], 'overrides.stockOnHand'],
]);
