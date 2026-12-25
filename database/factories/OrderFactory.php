<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\Order;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates a direct order that waits for confirmation. Totals are fixed and do not follow the items.
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numerify('ORD-FAKE-######'),
            'quote_id' => null,
            'company_id' => Company::factory(),
            'vendor_id' => Vendor::factory(),
            'idempotency_key' => null,
            'placed_by' => fn (array $attributes) => User::factory()->state(['company_id' => $attributes['company_id']]),
            'confirmed_by' => null,
            'status' => OrderStatus::PendingConfirmation,
            'currency' => 'USD',
            'tax_rate_bps' => 2300,
            'subtotal_cents' => 10_000,
            'tax_cents' => 2_300,
            'total_cents' => 12_300,
        ];
    }

    public function fromQuote(Quote $quote): static
    {
        return $this->confirmed()->state([
            'quote_id' => $quote->id,
            'company_id' => $quote->company_id,
            'vendor_id' => $quote->vendor_id,
            'currency' => $quote->currency,
            'tax_rate_bps' => $quote->tax_rate_bps,
            'subtotal_cents' => $quote->subtotal_cents,
            'tax_cents' => $quote->tax_cents,
            'total_cents' => $quote->total_cents,
        ]);
    }

    public function confirmed(): static
    {
        return $this->state([
            'status' => OrderStatus::Confirmed,
            'confirmed_by' => fn (array $attributes) => User::factory()->vendorManager()->state(['vendor_id' => $attributes['vendor_id']]),
            'confirmed_at' => now(),
        ]);
    }

    public function partiallyFulfilled(): static
    {
        return $this->confirmed()->state(['status' => OrderStatus::PartiallyFulfilled]);
    }

    public function fulfilled(): static
    {
        return $this->confirmed()->state([
            'status' => OrderStatus::Fulfilled,
            'fulfilled_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state([
            'status' => OrderStatus::Cancelled,
            'cancellation_reason' => 'Ordered by mistake.',
            'cancelled_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state([
            'status' => OrderStatus::Expired,
            'expired_at' => now(),
        ]);
    }
}
