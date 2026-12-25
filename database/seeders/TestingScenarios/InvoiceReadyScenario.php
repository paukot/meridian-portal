<?php

declare(strict_types=1);

namespace Database\Seeders\TestingScenarios;

use App\Enums\DemoPersona;
use App\Models\Company;
use Database\Seeders\QuoteBuilder;

/**
 * An approved quote of company A that becomes an order and a PDF invoice with one click.
 */
class InvoiceReadyScenario extends Scenario
{
    public function __construct(private readonly QuoteBuilder $quotes) {}

    public function build(array $overrides): array
    {
        $valve = $this->product('INVOICE-SKU-001', 'Invoice test valve', 12_500, 100);
        $seal = $this->product('INVOICE-SKU-002', 'Invoice test seal', 1_999, 100);
        $buyer = $this->user(DemoPersona::BuyerA);
        $quote = $this->withJobsInline(fn () => $this->quotes->approved(
            $buyer,
            $this->user(DemoPersona::VendorManager),
            [$valve->id => 3, $seal->id => 7],
        ));

        return [
            'quote_id' => $quote->id,
            'quote_number' => $quote->number,
            'vendor_tax_id' => $this->vendor()->tax_id,
            'company_tax_id' => Company::query()->findOrFail($buyer->company_id)->tax_id,
            'expected_total_cents' => $quote->total_cents,
        ];
    }
}
