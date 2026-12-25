<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\CreditExposureData;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;

/**
 * The only place that adds up a company's credit exposure (ADR-010). An order gets its invoice in
 * the transaction that confirms it, so unconfirmed orders plus open invoices count each order once.
 */
class CreditExposureCalculator
{
    /**
     * Lock the company row first when a decision depends on the result.
     */
    public function forCompany(Company $company): CreditExposureData
    {
        $unbilledCents = (int) Order::query()
            ->forCompany($company->id)
            ->where('status', OrderStatus::PendingConfirmation)
            ->sum('total_cents');

        $unpaidCents = (int) Invoice::query()
            ->forCompany($company->id)
            ->whereIn('status', [InvoiceStatus::Generating, InvoiceStatus::Issued, InvoiceStatus::Overdue])
            ->sum('total_cents');

        return new CreditExposureData($company->credit_limit_cents, $unbilledCents + $unpaidCents);
    }
}
