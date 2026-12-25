<?php

declare(strict_types=1);

namespace App\Actions\BulkImports;

use App\Actions\Quotes\CreateDraftQuoteAction;
use App\Data\RequestedLinesData;
use App\Enums\BulkImportRowStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\BulkImport;
use App\Models\Quote;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConvertBulkImportToQuoteAction
{
    public function __construct(
        private readonly CreateDraftQuoteAction $createDraftQuote,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Put the valid rows of an import on a new draft quote. Works once per import.
     *
     * @throws InvalidStateTransitionException when the import already has a quote.
     * @throws ValidationException when it has no valid rows or more than a quote can hold.
     */
    public function execute(User $actor, BulkImport $import): Quote
    {
        return DB::transaction(function () use ($actor, $import): Quote {
            $import = BulkImport::query()->with(['company', 'vendor'])->lockForUpdate()->findOrFail($import->id);

            if ($import->resulting_quote_id !== null) {
                throw new InvalidStateTransitionException('Import has already been converted to a quote.');
            }

            if ($import->isInProgress() || $import->valid_rows === 0) {
                throw ValidationException::withMessages(['import' => 'This import has no valid rows for a quote.']);
            }

            $maxLines = config()->integer('meridian.max_lines');

            if ($import->valid_rows > $maxLines) {
                throw ValidationException::withMessages([
                    'import' => 'A quote can have at most '.number_format($maxLines).' lines. Split the file and upload the parts separately.',
                ]);
            }

            $quantities = [];

            $rows = $import->rows()
                ->where('status', BulkImportRowStatus::Valid)
                ->orderBy('row_number')
                ->get(['resolved_product_id', 'parsed_quantity']);

            foreach ($rows as $row) {
                $quantities[(int) $row->resolved_product_id] = (int) $row->parsed_quantity;
            }

            $quote = $this->createDraftQuote->execute($actor, $import->company, $import->vendor, new RequestedLinesData(
                quantities: $quantities,
                notes: "Imported from {$import->original_filename}",
            ));
            $import->update(['resulting_quote_id' => $quote->id]);

            $this->auditLogger->record(
                'bulk_import.converted_to_quote',
                $import,
                $actor,
                newValues: ['resulting_quote_id' => $quote->id],
                metadata: ['quote' => $quote->number],
            );

            return $quote;
        });
    }
}
