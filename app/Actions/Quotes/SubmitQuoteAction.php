<?php

declare(strict_types=1);

namespace App\Actions\Quotes;

use App\Enums\QuoteStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\ProductUnavailableException;
use App\Models\Company;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditLogger;
use App\Services\CreditExposureCalculator;
use App\Services\LinePricer;
use App\Services\PortalNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitQuoteAction
{
    public function __construct(
        private readonly CreditExposureCalculator $creditExposure,
        private readonly LinePricer $linePricer,
        private readonly AuditLogger $auditLogger,
        private readonly PortalNotifier $notifier,
    ) {}

    /**
     * Send a draft to the vendor, or approve it at once when the company opted in, it fits the
     * credit limit and its prices are still current. Prices stay as the draft recorded them (ADR-002). The company lock makes
     * submissions take turns, so two quotes cannot both use the same credit.
     *
     * @throws InvalidStateTransitionException
     * @throws ValidationException when the quote has no lines.
     */
    public function execute(User $actor, Quote $quote): Quote
    {
        return DB::transaction(function () use ($actor, $quote): Quote {
            $company = Company::query()->lockForUpdate()->findOrFail($quote->company_id);
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);

            $quote->status->assertTransitionTo(QuoteStatus::Submitted);
            $vendor = Vendor::query()->findOrFail($quote->vendor_id);
            $this->linePricer->ensureCanTrade($company, $vendor);

            if (! $quote->items()->exists()) {
                throw ValidationException::withMessages(['items' => 'Add at least one product before you submit.']);
            }

            $quote->update(['status' => QuoteStatus::Submitted, 'submitted_at' => now()]);
            $this->auditLogger->record(
                'quote.submitted',
                $quote,
                $actor,
                ['status' => QuoteStatus::Draft->value],
                ['status' => QuoteStatus::Submitted->value, 'total_cents' => $quote->total_cents],
            );

            if ($this->canAutoApprove($company, $quote) && $this->hasCurrentPrices($company, $vendor, $quote)) {
                $this->autoApprove($quote);
                $this->notifier->quoteApproved($quote);
            } else {
                $this->notifier->quoteSubmitted($quote);
            }

            return $quote;
        });
    }

    /**
     * Approved quotes become orders without another credit check, so the unused ones count here too.
     */
    private function canAutoApprove(Company $company, Quote $quote): bool
    {
        if (! $company->auto_approve_within_credit) {
            return false;
        }

        $outstandingApprovedCents = (int) Quote::query()
            ->forCompany($company->id)
            ->where('status', QuoteStatus::Approved)
            ->where('expires_at', '>', now())
            ->sum('total_cents');

        return $this->creditExposure->forCompany($company)->allows($outstandingApprovedCents + $quote->total_cents);
    }

    /**
     * A draft can be months old. Without a vendor to look at it, it may only be approved if pricing
     * it today gives the same unit prices and tax (ADR-002).
     */
    private function hasCurrentPrices(Company $company, Vendor $vendor, Quote $quote): bool
    {
        $items = $quote->items()->get();

        try {
            $priced = $this->linePricer->price($company, $vendor, $items->pluck('quantity', 'product_id')->all());
        } catch (ProductUnavailableException|ValidationException) {
            return false;
        }

        $currentUnitPrices = array_column($priced->lines, 'unit_price_cents', 'product_id');

        return $priced->taxRateBps === $quote->tax_rate_bps
            && $items->every(fn (QuoteItem $item): bool => $currentUnitPrices[$item->product_id] === $item->unit_price_cents);
    }

    /**
     * The buyer only submitted, so the audit entry names no actor.
     */
    private function autoApprove(Quote $quote): void
    {
        $quote->status->assertTransitionTo(QuoteStatus::Approved);
        $quote->update([
            'status' => QuoteStatus::Approved,
            'auto_approved' => true,
            'reviewed_at' => now(),
            'expires_at' => Quote::validityEnd(),
        ]);
        $this->auditLogger->record(
            'quote.auto_approved',
            $quote,
            oldValues: ['status' => QuoteStatus::Submitted->value],
            newValues: ['status' => QuoteStatus::Approved->value],
        );
    }
}
