<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates an invoice whose PDF is still being generated, with the totals of its order.
 *
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_number' => fake()->unique()->numerify('INV-FAKE-######'),
            'order_id' => Order::factory()->confirmed(),
            'vendor_id' => fn (array $attributes) => Order::query()->whereKey($attributes['order_id'])->value('vendor_id'),
            'company_id' => fn (array $attributes) => Order::query()->whereKey($attributes['order_id'])->value('company_id'),
            'status' => InvoiceStatus::Generating,
            'currency' => fn (array $attributes) => Order::query()->whereKey($attributes['order_id'])->value('currency'),
            'tax_rate_bps' => fn (array $attributes) => Order::query()->whereKey($attributes['order_id'])->value('tax_rate_bps'),
            'subtotal_cents' => fn (array $attributes) => Order::query()->whereKey($attributes['order_id'])->value('subtotal_cents'),
            'tax_cents' => fn (array $attributes) => Order::query()->whereKey($attributes['order_id'])->value('tax_cents'),
            'total_cents' => fn (array $attributes) => Order::query()->whereKey($attributes['order_id'])->value('total_cents'),
        ];
    }

    public function issued(): static
    {
        return $this->state([
            'status' => InvoiceStatus::Issued,
            'pdf_path' => fn (array $attributes): string => "invoices/{$attributes['vendor_id']}/{$attributes['invoice_number']}.pdf",
            'issued_at' => now(),
            'due_at' => now()->addDays(30),
        ]);
    }

    public function overdue(): static
    {
        return $this->issued()->state([
            'status' => InvoiceStatus::Overdue,
            'issued_at' => now()->subDays(31),
            'due_at' => now()->subDay(),
        ]);
    }

    public function paid(): static
    {
        return $this->issued()->state([
            'status' => InvoiceStatus::Paid,
            'paid_at' => now(),
        ]);
    }

    public function void(): static
    {
        return $this->state([
            'status' => InvoiceStatus::Void,
            'voided_at' => now(),
            'void_reason' => 'Order cancelled.',
        ]);
    }
}
