<?php

declare(strict_types=1);

namespace App\Actions\Quotes;

use App\Enums\QuoteStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Company;
use App\Models\Quote;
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
     * Send a draft to the vendor, or approve it at once when the company opted in and it fits the
     * credit limit. Prices stay as the draft recorded them (ADR-002). The company lock makes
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
            $this->linePricer->ensureCanTrade($company, Vendor::query()->findOrFail($quote->vendor_id));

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

            if ($this->canAutoApprove($company, $quote)) {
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
