<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Data\CsvRow;
use App\Enums\BulkImportRowStatus;
use App\Enums\BulkImportStatus;
use App\Models\BulkImport;
use App\Models\BulkImportRow;
use App\Services\AuditLogger;
use App\Services\CsvImportParser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Counts the validated rows and closes the import, once every chunk has finished or given up.
 */
#[Queue('default')]
#[Tries(3)]
#[Backoff([10, 30])]
#[Timeout(60)]
class FinalizeBulkImportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $importId) {}

    public function handle(CsvImportParser $parser, AuditLogger $auditLogger): void
    {
        $cacheKey = DB::transaction(function () use ($parser, $auditLogger): string {
            $import = BulkImport::query()->lockForUpdate()->findOrFail($this->importId);

            if (! $import->isInProgress()) {
                return $import->firstSeenRowsCacheKey();
            }

            if ($import->rows()->count() < $import->total_rows) {
                $this->recordUncheckedRows($import, $parser);
            }

            $validRows = $import->rows()->where('status', BulkImportRowStatus::Valid)->count();
            $failedRows = $import->rows()->where('status', BulkImportRowStatus::Invalid)->count();
            $oldStatus = $import->status;
            $status = match (true) {
                $validRows === 0 => BulkImportStatus::Failed,
                $failedRows === 0 => BulkImportStatus::Completed,
                default => BulkImportStatus::CompletedWithWarnings,
            };
            $oldStatus->assertTransitionTo($status);

            $import->update(['status' => $status, 'valid_rows' => $validRows, 'failed_rows' => $failedRows]);
            $auditLogger->record(
                'bulk_import.finalized',
                $import,
                oldValues: ['status' => $oldStatus->value],
                newValues: ['status' => $status->value, 'valid_rows' => $validRows, 'failed_rows' => $failedRows],
            );

            return $import->firstSeenRowsCacheKey();
        });

        Cache::forget($cacheKey);
    }

    /**
     * A chunk that failed every retry left its rows out. List them as failed, so the buyer sees them.
     */
    private function recordUncheckedRows(BulkImport $import, CsvImportParser $parser): void
    {
        $path = Storage::disk('local')->path($import->file_path);

        foreach ($parser->inspect($path)->chunks as $chunk) {
            BulkImportRow::query()->insertOrIgnore(array_map(
                fn (CsvRow $row): array => BulkImportRow::attributesFor($import, $row, 'Could not be checked. Upload this row again.'),
                $parser->rows($path, $chunk),
            ));
        }
    }
}
