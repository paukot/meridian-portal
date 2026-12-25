<?php

declare(strict_types=1);

namespace App\Actions\Quotes;

use App\Exceptions\InvalidStateTransitionException;
use App\Models\BulkImport;
use App\Models\Quote;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class DeleteDraftQuoteAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @throws InvalidStateTransitionException when the quote is no longer a draft.
     */
    public function execute(User $actor, Quote $quote): void
    {
        DB::transaction(function () use ($actor, $quote): void {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            $quote->ensureDraft();

            $this->auditLogger->record('quote.deleted', $quote, $actor, [
                'number' => $quote->number,
                ...$quote->draftSnapshot(),
            ]);

            // The import it came from blocks the delete, and can be converted again without it.
            BulkImport::query()->where('resulting_quote_id', $quote->id)->update(['resulting_quote_id' => null]);

            // The items go with it through the foreign key.
            $quote->delete();
        });
    }
}
