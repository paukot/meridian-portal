<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\PricedLinesData;
use App\Exceptions\CurrencyMismatchException;
use App\Exceptions\PartyInactiveException;
use App\Exceptions\ProductUnavailableException;
use App\Models\Company;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Validation\ValidationException;

/**
 * Turns product quantities into priced lines and totals at the current prices and VAT rate.
 */
class LinePricer
{
    /**
     * Keeps every total, and the VAT calculation on it, within exact integers in PHP and JavaScript.
     */
    private const int MAX_SUBTOTAL_CENTS = 99_999_999_999;

    public function __construct(private readonly PricingResolver $pricingResolver) {}

    /**
     * @param  array<int, int>  $quantities  Keyed by product ID.
     *
     * @throws PartyInactiveException
     * @throws CurrencyMismatchException
     * @throws ProductUnavailableException
     * @throws ValidationException when a product belongs to another vendor or the total is too large.
     */
    public function price(Company $company, Vendor $vendor, array $quantities): PricedLinesData
    {
        $this->ensureCanTrade($company, $vendor);

        $products = Product::query()
            ->forVendor($vendor->id)
            ->where('currency', $vendor->currency)
            ->whereKey(array_keys($quantities))
            ->get()
            ->toBase()
            ->keyBy('id');

        if ($products->count() !== count($quantities)) {
            throw ValidationException::withMessages(['items' => "Choose products from {$vendor->name}."]);
        }

        $prices = $this->pricingResolver->resolveMany($company, $products, $quantities);
        $lines = [];
        $subtotalCents = 0;

        foreach ($quantities as $productId => $quantity) {
            $product = $products[$productId];
            $price = $prices[$productId];
            $lineTotalCents = $quantity * $price->unitPriceCents;
            $subtotalCents += $lineTotalCents;

            if ($subtotalCents > self::MAX_SUBTOTAL_CENTS) {
                throw ValidationException::withMessages(['items' => 'The total is too large. Split it into smaller documents.']);
            }

            $lines[] = [
                'product_id' => $productId,
                'sku_snapshot' => $product->sku,
                'name_snapshot' => $product->name,
                'quantity' => $quantity,
                'unit_price_cents' => $price->unitPriceCents,
                'pricing_source' => $price->source,
                'applied_rule_id' => $price->appliedRuleId,
                'line_total_cents' => $lineTotalCents,
            ];
        }

        $taxCents = intdiv(($subtotalCents * $vendor->default_tax_rate_bps) + 5_000, 10_000);

        return new PricedLinesData(
            $lines,
            $vendor->currency,
            $vendor->default_tax_rate_bps,
            $subtotalCents,
            $taxCents,
            $subtotalCents + $taxCents,
        );
    }

    /**
     * @throws PartyInactiveException
     * @throws CurrencyMismatchException
     */
    public function ensureCanTrade(Company $company, Vendor $vendor): void
    {
        foreach ([$company, $vendor] as $party) {
            if (! $party->is_active) {
                throw new PartyInactiveException($party->name);
            }
        }

        if ($company->currency !== $vendor->currency) {
            throw new CurrencyMismatchException($company->currency, $vendor->currency);
        }
    }
}
