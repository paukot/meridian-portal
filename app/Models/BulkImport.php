<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BulkImportRowStatus;
use App\Enums\BulkImportStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonInterface;
use Database\Factories\BulkImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int $vendor_id
 * @property int $uploaded_by
 * @property string|null $batch_id
 * @property string $original_filename
 * @property string $file_path
 * @property string $delimiter
 * @property BulkImportStatus $status
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $failed_rows
 * @property int|null $resulting_quote_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Company $company
 * @property-read Vendor $vendor
 * @property-read Collection<int, BulkImportRow> $rows
 * @property-read User $uploader
 * @property-read Quote|null $resultingQuote
 */
#[Fillable([
    'company_id',
    'vendor_id',
    'uploaded_by',
    'batch_id',
    'original_filename',
    'file_path',
    'delimiter',
    'status',
    'total_rows',
    'valid_rows',
    'failed_rows',
    'resulting_quote_id',
])]
class BulkImport extends Model
{
    /** @use HasFactory<BulkImportFactory> */
    use BelongsToCompany, BelongsToVendor, HasFactory;

    /**
     * @return HasMany<BulkImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(BulkImportRow::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function resultingQuote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'resulting_quote_id');
    }

    public function isInProgress(): bool
    {
        return in_array($this->status, [BulkImportStatus::Pending, BulkImportStatus::Processing], true);
    }

    /**
     * Where the row that first used each SKU is kept while chunks run in parallel.
     */
    public function firstSeenRowsCacheKey(): string
    {
        return "bulk_import:{$this->id}:first_seen_skus";
    }

    /**
     * The stored totals are only final once the import is. Until then, count what is there.
     *
     * @return array{valid_rows: int, failed_rows: int}
     */
    public function rowCounts(): array
    {
        if (! $this->isInProgress()) {
            return ['valid_rows' => $this->valid_rows, 'failed_rows' => $this->failed_rows];
        }

        return [
            'valid_rows' => $this->rows()->where('status', BulkImportRowStatus::Valid)->count(),
            'failed_rows' => $this->rows()->where('status', BulkImportRowStatus::Invalid)->count(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BulkImportStatus::class,
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'failed_rows' => 'integer',
        ];
    }
}
