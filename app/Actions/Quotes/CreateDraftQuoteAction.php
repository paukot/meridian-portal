<?php

declare(strict_types=1);

namespace App\Actions\Quotes;

use App\Contracts\DocumentNumberGenerator;
use App\Data\RequestedLinesData;
use App\Enums\QuoteStatus;
use App\Models\Company;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditLogger;
use App\Services\LinePricer;
use Illuminate\Support\Facades\DB;

class CreateDraftQuoteAction
{
    public function __construct(
        private readonly LinePricer $linePricer,
        private readonly DocumentNumberGenerator $numbers,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Snapshot current prices and the vendor's VAT rate into a new draft. The shared locks stop an
     * admin from changing the currency or deactivating either party before the draft is saved.
     */
    public function execute(User $actor, Company $company, Vendor $vendor, RequestedLinesData $data): Quote
    {
        return DB::transaction(function () use ($actor, $company, $vendor, $data): Quote {
            $company = Company::query()->sharedLock()->findOrFail($company->id);
            $vendor = Vendor::query()->sharedLock()->findOrFail($vendor->id);
            $priced = $this->linePricer->price($company, $vendor, $data->quantities);

            $quote = Quote::query()->create([
                'number' => $this->numbers->nextQuoteNumber(),
                'company_id' => $company->id,
                'vendor_id' => $vendor->id,
                'created_by' => $actor->id,
                'status' => QuoteStatus::Draft,
                'notes' => $data->notes,
                ...$priced->totals(),
            ]);
            $quote->items()->createMany($priced->lines);

            $this->auditLogger->record('quote.created', $quote, $actor, null, $quote->draftSnapshot());

            return $quote;
        });
    }
}
