<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BulkImportRowStatus;
use Carbon\CarbonInterface;
use Database\Factories\BulkImportRowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $bulk_import_id
 * @property int $row_number
 * @property string $raw_sku
 * @property string $raw_quantity
 * @property string|null $raw_notes
 * @property int|null $resolved_product_id
 * @property int|null $parsed_quantity
 * @property BulkImportRowStatus $status
 * @property string|null $error_message
 * @property CarbonInterface|null $created_at
 * @property-read BulkImport $bulkImport
 * @property-read Product|null $resolvedProduct
 */
#[Fillable([
    'bulk_import_id',
    'row_number',
    'raw_sku',
    'raw_quantity',
    'raw_notes',
    'resolved_product_id',
    'parsed_quantity',
    'status',
    'error_message',
])]
class BulkImportRow extends Model
{
    /** @use HasFactory<BulkImportRowFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<BulkImport, $this>
     */
    public function bulkImport(): BelongsTo
    {
        return $this->belongsTo(BulkImport::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function resolvedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'resolved_product_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'parsed_quantity' => 'integer',
            'status' => BulkImportRowStatus::class,
        ];
    }
}
