<?php

declare(strict_types=1);

namespace App\Actions\BulkImports;

use App\Data\CsvChunk;
use App\Enums\BulkImportStatus;
use App\Exceptions\CurrencyMismatchException;
use App\Exceptions\PartyInactiveException;
use App\Jobs\FinalizeBulkImportJob;
use App\Jobs\ProcessBulkImportChunkJob;
use App\Models\BulkImport;
use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CsvImportParser;
use App\Services\LinePricer;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class InitiateBulkImportAction
{
    public function __construct(
        private readonly LinePricer $linePricer,
        private readonly CsvImportParser $parser,
    ) {}

    /**
     * Check an uploaded order file, keep a private copy and queue its rows for validation.
     *
     * @param  string  $sourcePath  Where the upload is now.
     * @param  string  $originalName  What the buyer called it. Only ever shown, never used as a path.
     *
     * @throws PartyInactiveException
     * @throws CurrencyMismatchException
     * @throws ValidationException when the file cannot be imported.
     */
    public function execute(User $actor, Company $company, Vendor $vendor, string $sourcePath, string $originalName): BulkImport
    {
        $this->linePricer->ensureCanTrade($company, $vendor);
        $summary = $this->parser->inspect($sourcePath);

        $import = BulkImport::query()->create([
            'company_id' => $company->id,
            'vendor_id' => $vendor->id,
            'uploaded_by' => $actor->id,
            'original_filename' => mb_substr(mb_scrub($originalName, 'UTF-8'), 0, 255),
            'file_path' => $this->store($company, $sourcePath),
            'delimiter' => $summary->delimiter,
            'status' => BulkImportStatus::Pending,
            'total_rows' => $summary->rowCount,
        ]);
        Cache::put($import->firstSeenRowsCacheKey(), $summary->firstSeenRows, now()->addHour());

        $importId = $import->id;
        $batch = Bus::batch(array_map(
            fn (CsvChunk $chunk): ProcessBulkImportChunkJob => new ProcessBulkImportChunkJob($importId, $chunk),
            $summary->chunks,
        ))
            ->name("bulk-import:{$importId}")
            ->onQueue('imports')
            ->allowFailures()
            ->finally(static function () use ($importId): void {
                FinalizeBulkImportJob::dispatch($importId);
            })
            ->dispatch();
        $import->update(['batch_id' => $batch->id]);

        return $import;
    }

    private function store(Company $company, string $sourcePath): string
    {
        $path = "bulk-imports/{$company->id}/".Str::uuid().'.csv';
        $source = fopen($sourcePath, 'rb');

        if ($source === false || ! Storage::disk('local')->writeStream($path, $source)) {
            throw new RuntimeException('Could not store the uploaded file.');
        }

        return $path;
    }
}
