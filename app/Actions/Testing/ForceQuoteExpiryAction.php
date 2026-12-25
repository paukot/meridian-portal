<?php

declare(strict_types=1);

namespace App\Actions\Testing;

use App\Actions\Quotes\ExpireQuotesAction;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ForceQuoteExpiryAction
{
    public function __construct(private readonly ExpireQuotesAction $expireQuotes) {}

    /**
     * Expire matching approved quotes now. One transaction, so the scheduler cannot expire them
     * first and make the returned count wrong.
     */
    public function execute(?int $quoteId = null): int
    {
        return DB::transaction(function () use ($quoteId): int {
            Quote::query()
                ->where('status', QuoteStatus::Approved)
                ->when($quoteId, fn (Builder $query, int $quoteId) => $query->whereKey($quoteId))
                ->update(['expires_at' => now()->subMinute()]);

            return $this->expireQuotes->execute($quoteId);
        });
    }
}
