<?php

declare(strict_types=1);

namespace Database\Seeders\TestingScenarios;

use App\Actions\Orders\ConvertQuoteToOrderAction;
use App\Enums\DemoPersona;
use App\Models\Invoice;
use Database\Seeders\QuoteBuilder;
use Illuminate\Support\Str;

/**
 * One document of every kind that belongs to company A, for buyer B to be refused.
 */
class TenantIsolationScenario extends Scenario
{
    public function __construct(
        private readonly QuoteBuilder $quotes,
        private readonly ConvertQuoteToOrderAction $convertQuote,
    ) {}

    public function build(array $overrides): array
    {
        $lines = [$this->product('TENANT-SKU-001', 'Tenant test filter', 5_000, 100)->id => 2];
        $buyer = $this->user(DemoPersona::BuyerA);
        $manager = $this->user(DemoPersona::VendorManager);

        return $this->withJobsInline(function () use ($lines, $buyer, $manager): array {
            $draft = $this->quotes->draft($buyer, $manager, $lines);
            $approved = $this->quotes->approved($buyer, $manager, $lines);
            $order = $this->convertQuote->execute(
                $buyer,
                $this->quotes->approved($buyer, $manager, $lines),
                Str::uuid()->toString(),
            );
            $invoice = Invoice::query()->where('order_id', $order->id)->sole();

            return [
                'draft_quote_id' => $draft->id,
                'approved_quote_id' => $approved->id,
                'order_id' => $order->id,
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
            ];
        });
    }
}
