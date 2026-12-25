<?php

declare(strict_types=1);

namespace App\Actions\Quotes;

use App\Enums\QuoteStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Quote;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PortalNotifier;
use Illuminate\Support\Facades\DB;

class ApproveQuoteAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PortalNotifier $notifier,
    ) {}

    /**
     * A vendor may knowingly approve above the credit limit, so this does not check it.
     *
     * @throws InvalidStateTransitionException
     */
    public function execute(User $actor, Quote $quote): Quote
    {
        return DB::transaction(function () use ($actor, $quote): Quote {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            $quote->status->assertTransitionTo(QuoteStatus::Approved);

            $quote->update([
                'status' => QuoteStatus::Approved,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'expires_at' => Quote::validityEnd(),
            ]);

            $this->auditLogger->record(
                'quote.approved',
                $quote,
                $actor,
                ['status' => QuoteStatus::Submitted->value],
                ['status' => QuoteStatus::Approved->value],
            );
            $this->notifier->quoteApproved($quote);

            return $quote;
        });
    }
}
