<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\QuoteStatus;
use App\Models\Company;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates a draft. Totals are fixed and do not follow the items.
 *
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numerify('QT-FAKE-######'),
            'company_id' => Company::factory(),
            'vendor_id' => Vendor::factory(),
            'created_by' => fn (array $attributes) => User::factory()->state(['company_id' => $attributes['company_id']]),
            'reviewed_by' => null,
            'status' => QuoteStatus::Draft,
            'currency' => 'USD',
            'tax_rate_bps' => 2300,
            'subtotal_cents' => 10_000,
            'tax_cents' => 2_300,
            'total_cents' => 12_300,
            'auto_approved' => false,
        ];
    }

    public function submitted(): static
    {
        return $this->state([
            'status' => QuoteStatus::Submitted,
            'submitted_at' => now(),
        ]);
    }

    public function approved(): static
    {
        return $this->state([
            'status' => QuoteStatus::Approved,
            'reviewed_by' => fn (array $attributes) => User::factory()->vendorManager()->state(['vendor_id' => $attributes['vendor_id']]),
            'submitted_at' => now()->subHour(),
            'reviewed_at' => now(),
            'expires_at' => now()->addDays(14),
        ]);
    }

    public function rejected(): static
    {
        return $this->state([
            'status' => QuoteStatus::Rejected,
            'reviewed_by' => fn (array $attributes) => User::factory()->vendorManager()->state(['vendor_id' => $attributes['vendor_id']]),
            'rejection_reason' => 'Quantity not available this quarter.',
            'submitted_at' => now()->subHour(),
            'reviewed_at' => now(),
        ]);
    }

    public function converted(): static
    {
        return $this->approved()->state(['status' => QuoteStatus::Converted]);
    }

    public function expired(): static
    {
        return $this->approved()->state([
            'status' => QuoteStatus::Expired,
            'expires_at' => now()->subMinute(),
        ]);
    }
}
