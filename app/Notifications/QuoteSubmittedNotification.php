<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Quote;
use Illuminate\Support\Number;

class QuoteSubmittedNotification extends PortalNotification
{
    public function __construct(private readonly Quote $quote) {}

    protected function event(): string
    {
        return 'quote.submitted';
    }

    protected function title(): string
    {
        return "Quote {$this->quote->number} needs your review";
    }

    protected function body(): string
    {
        return "{$this->quote->company->name} asks for a quote of ".Number::currency($this->quote->total_cents / 100, $this->quote->currency).'.';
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
