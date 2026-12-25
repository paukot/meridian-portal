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

class RejectQuoteAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PortalNotifier $notifier,
    ) {}

    /**
     * @param  non-empty-string  $reason  Shown to the buyer.
     *
     * @throws InvalidStateTransitionException
     */
    public function execute(User $actor, Quote $quote, string $reason): Quote
    {
        return DB::transaction(function () use ($actor, $quote, $reason): Quote {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            $quote->status->assertTransitionTo(QuoteStatus::Rejected);

            $quote->update([
                'status' => QuoteStatus::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->auditLogger->record(
                'quote.rejected',
                $quote,
                $actor,
                ['status' => QuoteStatus::Submitted->value],
                ['status' => QuoteStatus::Rejected->value],
                ['reason' => $reason],
            );
            $this->notifier->quoteRejected($quote);

            return $quote;
        });
    }
}
