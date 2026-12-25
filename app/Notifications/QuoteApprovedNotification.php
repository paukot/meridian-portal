<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Quote;

class QuoteApprovedNotification extends PortalNotification
{
    public function __construct(private readonly Quote $quote) {}

    protected function event(): string
    {
        return 'quote.approved';
    }

    protected function title(): string
    {
        return "Quote {$this->quote->number} approved";
    }

    protected function body(): string
    {
        return "Turn it into an order before {$this->quote->expires_at?->format('j M Y, H:i')} UTC.";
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
