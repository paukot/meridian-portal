<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\BulkImportRowStatus;
use App\Models\BulkImport;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadBulkImportErrorsController extends Controller
{
    /**
     * The columns match an upload, so a buyer can correct the file and import it again.
     */
    public function __invoke(BulkImport $bulkImport): StreamedResponse
    {
        Gate::authorize('view', $bulkImport);

        return response()->streamDownload(function () use ($bulkImport): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                return;
            }

            fputcsv($output, ['row_number', 'sku', 'quantity', 'notes', 'error_message'], $bulkImport->delimiter, '"', '', "\r\n");

            $rows = $bulkImport->rows()->where('status', BulkImportRowStatus::Invalid)->orderBy('row_number')->lazy(500);

            foreach ($rows as $row) {
                fputcsv($output, [
                    $row->row_number,
                    $this->withoutFormula($row->raw_sku),
                    $this->withoutFormula($row->raw_quantity),
                    $this->withoutFormula((string) $row->raw_notes),
                    $row->error_message,
                ], $bulkImport->delimiter, '"', '', "\r\n");
            }

            fclose($output);
        }, "bulk-import-{$bulkImport->id}-errors.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Excel runs cells that start like a formula, even from a CSV file. A leading quote stops it.
     */
    private function withoutFormula(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'{$value}" : $value;
    }
}
