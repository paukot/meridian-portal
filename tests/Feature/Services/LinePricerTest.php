<?php

declare(strict_types=1);

use App\Exceptions\CurrencyMismatchException;
use App\Exceptions\PartyInactiveException;
use App\Exceptions\ProductUnavailableException;
use App\Models\Company;
use App\Models\Product;
use App\Models\Vendor;
use App\Services\LinePricer;
use Illuminate\Validation\ValidationException;

it('rounds VAT half up once for the whole document', function (array $prices, int $taxRateBps, int $taxCents): void {
    $vendor = Vendor::factory()->create(['default_tax_rate_bps' => $taxRateBps]);
    $quantities = [];

    foreach ($prices as $cents) {
        $quantities[Product::factory()->for($vendor)->create(['base_price_cents' => $cents])->id] = 1;
    }

    $priced = app(LinePricer::class)->price(Company::factory()->create(), $vendor, $quantities);

    expect($priced->subtotalCents)->toBe(array_sum($prices))
        ->and($priced->taxCents)->toBe($taxCents)
        ->and($priced->totalCents)->toBe(array_sum($prices) + $taxCents);
})->with([
    // The same cases as resources/js/composables/documentTotals.test.ts, so the two cannot drift apart.
    'whole amount' => [[10_000], 2_300, 2_300],
    'exactly half a cent' => [[1], 5_000, 1],
    'just under half a cent' => [[1], 4_999, 0],
    'rounded per document, not per line' => [[333, 333, 333], 2_300, 230],
    'no VAT' => [[10_000], 0, 0],
    'largest total' => [[99_999_999_999], 10_000, 99_999_999_999],
]);

it('refuses a total that would lose precision', function (): void {
    $product = Product::factory()->create(['base_price_cents' => 99_999_999_999]);

    app(LinePricer::class)->price(Company::factory()->create(), $product->vendor, [$product->id => 2]);
})->throws(ValidationException::class, 'too large');

it('refuses a product of another vendor', function (): void {
    app(LinePricer::class)->price(
        Company::factory()->create(),
        Vendor::factory()->create(),
        [Product::factory()->create()->id => 1],
    );
})->throws(ValidationException::class);

it('refuses parties and products that cannot trade', function (Closure $arrange, string $exception): void {
    $company = Company::factory()->create();
    $product = Product::factory()->create();
    $arrange($company, $product);

    expect(fn () => app(LinePricer::class)->price($company->refresh(), $product->vendor->refresh(), [$product->id => 1]))
        ->toThrow($exception);
})->with([
    'inactive company' => [fn (Company $company) => $company->update(['is_active' => false]), PartyInactiveException::class],
    'inactive vendor' => [fn (Company $company, Product $product) => $product->vendor->update(['is_active' => false]), PartyInactiveException::class],
    'inactive product' => [fn (Company $company, Product $product) => $product->update(['is_active' => false]), ProductUnavailableException::class],
    'another currency' => [fn (Company $company) => $company->update(['currency' => 'EUR']), CurrencyMismatchException::class],
]);
