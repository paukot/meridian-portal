<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Quote;
use App\Models\User;
use App\Notifications\InvoiceIssuedNotification;
use App\Notifications\InvoiceOverdueNotification;
use App\Notifications\OrderConfirmedNotification;
use App\Notifications\PortalNotification;
use App\Notifications\QuoteApprovedNotification;
use App\Notifications\QuoteRejectedNotification;
use App\Notifications\QuoteSubmittedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

/**
 * Decides who hears about what. Safe to call inside a transaction: nothing is queued until it
 * commits. Deactivated users are left out.
 */
class PortalNotifier
{
    public function quoteSubmitted(Quote $quote): void
    {
        $this->send($this->managersOf($quote->vendor_id), new QuoteSubmittedNotification($quote));
    }

    public function quoteApproved(Quote $quote): void
    {
        $this->send(User::query()->whereKey($quote->created_by), new QuoteApprovedNotification($quote));
    }

    public function quoteRejected(Quote $quote): void
    {
        $this->send(User::query()->whereKey($quote->created_by), new QuoteRejectedNotification($quote));
    }

    public function orderConfirmed(Order $order): void
    {
        $this->send(
            $this->managersOf($order->vendor_id)->orWhere('id', $order->placed_by),
            new OrderConfirmedNotification($order),
        );
    }

    public function invoiceIssued(Invoice $invoice): void
    {
        $this->send(User::query()->whereKey($invoice->order->placed_by), new InvoiceIssuedNotification($invoice));
    }

    public function invoiceOverdue(Invoice $invoice): void
    {
        $this->send(
            User::query()->where('company_id', $invoice->company_id)->orWhere('role', UserRole::FinanceAdmin),
            new InvoiceOverdueNotification($invoice),
        );
    }

    /**
     * @return Builder<User>
     */
    private function managersOf(int $vendorId): Builder
    {
        return User::query()->where('vendor_id', $vendorId);
    }

    /**
     * @param  Builder<User>  $recipients
     */
    private function send(Builder $recipients, PortalNotification $notification): void
    {
        Notification::send($recipients->get()->where('is_active', true), $notification);
    }
}
