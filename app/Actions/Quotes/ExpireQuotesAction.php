<?php

declare(strict_types=1);

namespace App\Actions\Quotes;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ExpireQuotesAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Expire approved quotes whose validity has ended. Each quote gets its own short transaction,
     * so a long backlog never blocks buyers and a failure keeps the quotes already done.
     *
     * @param  int|null  $quoteId  Only look at this quote.
     * @return int How many quotes expired.
     */
    public function execute(?int $quoteId = null): int
    {
        $expired = 0;

        $this->dueQuotes()
            ->when($quoteId, fn (Builder $query, int $quoteId) => $query->whereKey($quoteId))
            ->select('id')
            ->chunkById(200, function (iterable $quotes) use (&$expired): void {
                foreach ($quotes as $quote) {
                    $expired += $this->expire($quote->id) ? 1 : 0;
                }
            });

        return $expired;
    }

    /**
     * Checks again under the lock, because the buyer may have ordered in the meantime.
     */
    private function expire(int $quoteId): bool
    {
        return DB::transaction(function () use ($quoteId): bool {
            $quote = $this->dueQuotes()->whereKey($quoteId)->lockForUpdate()->first();

            if ($quote === null) {
                return false;
            }

            $quote->status->assertTransitionTo(QuoteStatus::Expired);
            $quote->update(['status' => QuoteStatus::Expired]);

            $this->auditLogger->record(
                'quote.expired',
                $quote,
                oldValues: ['status' => QuoteStatus::Approved->value],
                newValues: ['status' => QuoteStatus::Expired->value],
            );

            return true;
        });
    }

    /**
     * @return Builder<Quote>
     */
    private function dueQuotes(): Builder
    {
        return Quote::query()
            ->where('status', QuoteStatus::Approved)
            ->where('expires_at', '<=', now());
    }
}
