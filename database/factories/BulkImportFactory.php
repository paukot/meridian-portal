<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BulkImportStatus;
use App\Models\BulkImport;
use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BulkImport>
 */
class BulkImportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'vendor_id' => Vendor::factory(),
            'uploaded_by' => fn (array $attributes) => User::factory()->state(['company_id' => $attributes['company_id']]),
            'batch_id' => null,
            'original_filename' => 'order.csv',
            'file_path' => fn (): string => 'bulk-imports/'.fake()->uuid().'.csv',
            'delimiter' => ',',
            'status' => BulkImportStatus::Pending,
            'total_rows' => 0,
            'valid_rows' => 0,
            'failed_rows' => 0,
            'resulting_quote_id' => null,
        ];
    }

    public function processing(): static
    {
        return $this->state([
            'status' => BulkImportStatus::Processing,
            'total_rows' => 2,
        ]);
    }

    public function completed(): static
    {
        return $this->state([
            'status' => BulkImportStatus::Completed,
            'total_rows' => 2,
            'valid_rows' => 2,
        ]);
    }

    public function completedWithWarnings(): static
    {
        return $this->state([
            'status' => BulkImportStatus::CompletedWithWarnings,
            'total_rows' => 2,
            'valid_rows' => 1,
            'failed_rows' => 1,
        ]);
    }

    public function failed(): static
    {
        return $this->state([
            'status' => BulkImportStatus::Failed,
            'total_rows' => 2,
            'failed_rows' => 2,
        ]);
    }
}
