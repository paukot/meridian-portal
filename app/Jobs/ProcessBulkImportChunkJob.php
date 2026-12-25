<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Data\CsvChunk;
use App\Data\CsvRow;
use App\Enums\BulkImportStatus;
use App\Models\BulkImport;
use App\Models\BulkImportRow;
use App\Models\Product;
use App\Services\CsvImportParser;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Validates one slice of an order file. Running it twice changes nothing.
 */
#[Queue('imports')]
#[Tries(3)]
#[Backoff([10, 30])]
#[Timeout(120)]
class ProcessBulkImportChunkJob implements ShouldQueue
{
    use Batchable, Queueable;

    public const int MAX_QUANTITY = 100_000;

    public function __construct(
        public readonly int $importId,
        public readonly CsvChunk $chunk,
    ) {}

    public function handle(CsvImportParser $parser): void
    {
        BulkImport::query()
            ->whereKey($this->importId)
            ->where('status', BulkImportStatus::Pending)
            ->update(['status' => BulkImportStatus::Processing]);

        $import = BulkImport::query()->with('vendor')->findOrFail($this->importId);
        $path = Storage::disk('local')->path($import->file_path);
        $rows = $parser->rows($path, $this->chunk);

        /** @var array<array-key, int> $firstSeenRows */
        $firstSeenRows = Cache::remember(
            $import->firstSeenRowsCacheKey(),
            now()->addHour(),
            fn (): array => $parser->inspect($path)->firstSeenRows,
        );
        $products = Product::query()
            ->forVendor($import->vendor_id)
            ->where('currency', $import->vendor->currency)
            ->whereIn('sku', array_map(fn (CsvRow $row): string => $row->sku, $rows))
            ->get(['id', 'sku', 'is_active'])
            ->keyBy('sku');

        BulkImportRow::query()->insertOrIgnore(array_map(function (CsvRow $row) use ($import, $products, $firstSeenRows): array {
            $product = $products->get($row->sku);
            $quantity = $this->quantity($row);
            $error = $this->error($row, $product, $quantity, $firstSeenRows);

            return BulkImportRow::attributesFor($import, $row, $error, $product?->id, $quantity);
        }, $rows));
    }

    /**
     * @param  array<array-key, int>  $firstSeenRows
     */
    private function error(CsvRow $row, ?Product $product, ?int $quantity, array $firstSeenRows): ?string
    {
        $firstSeenRow = $firstSeenRows[$row->sku] ?? $row->number;

        return match (true) {
            $row->sku === '' => 'SKU is missing',
            $product === null => 'Unknown SKU for this vendor',
            ! $product->is_active => 'Product is no longer available',
            $firstSeenRow !== $row->number => "Duplicate SKU in upload (first seen on row {$firstSeenRow})",
            $quantity === null => 'Quantity must be a whole number from 1 to '.number_format(self::MAX_QUANTITY),
            default => null,
        };
    }

    private function quantity(CsvRow $row): ?int
    {
        if (preg_match('/^\d{1,6}$/D', $row->quantity) !== 1) {
            return null;
        }

        $quantity = (int) $row->quantity;

        return $quantity >= 1 && $quantity <= self::MAX_QUANTITY ? $quantity : null;
    }
}
