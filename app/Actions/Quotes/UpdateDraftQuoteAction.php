<?php

declare(strict_types=1);

namespace App\Actions\Quotes;

use App\Data\RequestedLinesData;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Company;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditLogger;
use App\Services\LinePricer;
use Illuminate\Support\Facades\DB;

class UpdateDraftQuoteAction
{
    public function __construct(
        private readonly LinePricer $linePricer,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Replace the lines and price them again at current prices. The vendor never changes.
     *
     * @throws InvalidStateTransitionException when the quote is no longer a draft.
     */
    public function execute(User $actor, Quote $quote, RequestedLinesData $data): Quote
    {
        return DB::transaction(function () use ($actor, $quote, $data): Quote {
            $company = Company::query()->sharedLock()->findOrFail($quote->company_id);
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            $quote->ensureDraft();

            $vendor = Vendor::query()->sharedLock()->findOrFail($quote->vendor_id);
            $priced = $this->linePricer->price($company, $vendor, $data->quantities);
            $before = $quote->draftSnapshot();

            $quote->update(['notes' => $data->notes, ...$priced->totals()]);
            $quote->items()->delete();
            $quote->items()->createMany($priced->lines);

            $after = $quote->draftSnapshot();

            if ($before !== $after) {
                $this->auditLogger->record('quote.updated', $quote, $actor, $before, $after);
            }

            return $quote;
        });
    }
}
