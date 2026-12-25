<?php

declare(strict_types=1);

use App\Enums\PricingSource;
use App\Exceptions\ProductUnavailableException;
use App\Models\Company;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\VolumeTier;
use App\Services\PricingResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo('2026-06-15 12:00:00');
    $this->resolver = app(PricingResolver::class);
    $this->company = Company::factory()->create();
    $this->product = Product::factory()->create(['base_price_cents' => 10_000]);

    $this->contract = function (int $cents, array $list = []): PriceList {
        $priceList = PriceList::factory()->create([
            'vendor_id' => $this->product->vendor_id,
            'company_id' => $this->company->id,
            ...$list,
        ]);
        PriceListItem::factory()->for($priceList)->for($this->product)->create(['unit_price_cents' => $cents]);

        return $priceList;
    };
});

it('falls back to the base price', function (): void {
    $price = $this->resolver->resolve($this->company, $this->product, 1);

    expect($price->unitPriceCents)->toBe(10_000)
        ->and($price->source)->toBe(PricingSource::Base)
        ->and($price->appliedRuleId)->toBeNull()
        ->and($price->currency)->toBe('USD');
});

it('uses the contract price instead of a volume tier, without stacking', function (): void {
    VolumeTier::factory()->for($this->product)->create(['min_quantity' => 10, 'discount_bps' => 9_000]);
    $contract = ($this->contract)(8_200);

    $price = $this->resolver->resolve($this->company, $this->product, 10);

    expect($price->unitPriceCents)->toBe(8_200)
        ->and($price->source)->toBe(PricingSource::PriceList)
        ->and($price->appliedRuleId)->toBe($contract->id);
});

it('applies a contract only while it is valid', function (array $list, bool $applies): void {
    ($this->contract)(8_200, $list);

    expect($this->resolver->resolve($this->company, $this->product, 1)->source)
        ->toBe($applies ? PricingSource::PriceList : PricingSource::Base);
})->with([
    'open-ended' => [['valid_from' => '2026-01-01', 'valid_until' => null], true],
    'starts this second' => [['valid_from' => '2026-06-15 12:00:00'], true],
    'starts next second' => [['valid_from' => '2026-06-15 12:00:01'], false],
    'ends this second' => [['valid_from' => '2026-01-01', 'valid_until' => '2026-06-15 12:00:00'], true],
    'ended last second' => [['valid_from' => '2026-01-01', 'valid_until' => '2026-06-15 11:59:59'], false],
    'switched off' => [['valid_from' => '2026-01-01', 'is_active' => false], false],
]);

it('prices as of a given moment, whatever its time zone', function (): void {
    ($this->contract)(8_200, ['valid_from' => '2026-07-01 00:00:00']);

    $before = CarbonImmutable::parse('2026-07-01 01:59:59', 'Europe/Warsaw');

    expect($this->resolver->resolve($this->company, $this->product, 1, $before)->source)->toBe(PricingSource::Base)
        ->and($this->resolver->resolve($this->company, $this->product, 1, $before->addSecond())->source)->toBe(PricingSource::PriceList);
});

it('prefers the overlapping contract that started last, then the newest', function (): void {
    ($this->contract)(7_000, ['valid_from' => '2026-03-01']);
    ($this->contract)(7_500, ['valid_from' => '2026-03-01']);
    ($this->contract)(6_000, ['valid_from' => '2026-01-01']);

    expect($this->resolver->resolve($this->company, $this->product, 1)->unitPriceCents)->toBe(7_500);
});

it('ignores contracts of other companies and lists of other vendors', function (): void {
    ($this->contract)(8_200, ['company_id' => Company::factory()->create()->id]);
    $foreignList = PriceList::factory()->for($this->company)->create();
    PriceListItem::factory()->for($foreignList)->for($this->product)->create();

    expect($this->resolver->resolve($this->company, $this->product, 1)->source)->toBe(PricingSource::Base);
});

it('switches tiers exactly at their minimum quantity', function (int $quantity, int $expectedCents, PricingSource $source): void {
    VolumeTier::factory()->for($this->product)->create(['min_quantity' => 10, 'discount_bps' => 1_000]);
    VolumeTier::factory()->for($this->product)->create(['min_quantity' => 50, 'discount_bps' => 2_000]);

    $price = $this->resolver->resolve($this->company, $this->product, $quantity);

    expect($price->unitPriceCents)->toBe($expectedCents)->and($price->source)->toBe($source);
})->with([
    [9, 10_000, PricingSource::Base],
    [10, 9_000, PricingSource::VolumeTier],
    [49, 9_000, PricingSource::VolumeTier],
    [50, 8_000, PricingSource::VolumeTier],
]);

it('rounds half a cent of discount up and never drops below one cent', function (int $baseCents, int $discountBps, int $expectedCents): void {
    $product = Product::factory()->create(['base_price_cents' => $baseCents]);
    VolumeTier::factory()->for($product)->create(['min_quantity' => 2, 'discount_bps' => $discountBps]);

    expect($this->resolver->resolve($this->company, $product, 2)->unitPriceCents)->toBe($expectedCents);
})->with([
    'discount of 0.5 becomes 1' => [5, 1_000, 4],
    'discount of 0.4 becomes 0' => [4, 1_000, 4],
    'discount of 100.5 becomes 101' => [1_005, 1_000, 904],
    'nearly free' => [1, 9_999, 1],
]);

it('refuses an inactive product', function (): void {
    $this->resolver->resolve($this->company, Product::factory()->inactive()->create(['sku' => 'OLD-1']), 1);
})->throws(ProductUnavailableException::class, 'Product OLD-1 is no longer available.');

it('refuses a product without a quantity', function (): void {
    $this->resolver->resolveMany($this->company, collect([$this->product]), []);
})->throws(InvalidArgumentException::class);

it('refuses a quantity below one', function (int $quantity): void {
    $this->resolver->resolve($this->company, $this->product, $quantity);
})->with([0, -1])->throws(InvalidArgumentException::class);

it('prices many products of several vendors with two queries', function (): void {
    ($this->contract)(8_200);
    $products = Product::factory()->count(20)->create()->push($this->product);
    $products->each(fn (Product $product) => VolumeTier::factory()->for($product)->create());

    DB::enableQueryLog();
    $prices = $this->resolver->resolveMany($this->company, $products, $products->mapWithKeys(fn (Product $product): array => [$product->id => 10])->all());

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and($prices)->toHaveCount(21)
        ->and($prices[$this->product->id]->unitPriceCents)->toBe(8_200)
        ->and($prices[$products->first()->id]->unitPriceCents)->toBe(9_000);
});

it('lists the price at every quantity where it changes', function (): void {
    VolumeTier::factory()->for($this->product)->create(['min_quantity' => 50, 'discount_bps' => 2_000]);
    VolumeTier::factory()->for($this->product)->create(['min_quantity' => 10, 'discount_bps' => 1_000]);
    $cents = fn (): array => array_map(
        fn ($price): int => $price->unitPriceCents,
        $this->resolver->priceBreaks($this->company, collect([$this->product]))[$this->product->id],
    );

    expect($cents())->toBe([1 => 10_000, 10 => 9_000, 50 => 8_000]);

    ($this->contract)(8_200);

    expect($cents())->toBe([1 => 8_200]);
});
