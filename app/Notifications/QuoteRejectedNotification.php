<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Quote;

class QuoteRejectedNotification extends PortalNotification
{
    public function __construct(private readonly Quote $quote) {}

    protected function event(): string
    {
        return 'quote.rejected';
    }

    protected function title(): string
    {
        return "Quote {$this->quote->number} rejected";
    }

    protected function body(): string
    {
        return "{$this->quote->vendor->name} gave this reason: {$this->quote->rejection_reason}";
    }

    protected function entity(): Quote
    {
        return $this->quote;
    }

    protected function actionUrl(): string
    {
        return route('quotes.show', $this->quote, absolute: false);
    }
}
