<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\CreditExposureData;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;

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
        return $this->forCompanies(new Collection([$company]))[$company->id];
    }

    /**
     * @param  Collection<int, Company>  $companies
     * @return array<int, CreditExposureData> Keyed by company ID.
     */
    public function forCompanies(Collection $companies): array
    {
        $ids = $companies->modelKeys();

        $unbilledCents = Order::query()
            ->whereIn('company_id', $ids)
            ->where('status', OrderStatus::PendingConfirmation)
            ->groupBy('company_id')
            ->selectRaw('company_id, SUM(total_cents) AS cents')
            ->pluck('cents', 'company_id');

        $unpaidCents = Invoice::query()
            ->whereIn('company_id', $ids)
            ->whereIn('status', InvoiceStatus::unpaid())
            ->groupBy('company_id')
            ->selectRaw('company_id, SUM(total_cents) AS cents')
            ->pluck('cents', 'company_id');

        $exposures = [];

        foreach ($companies as $company) {
            $exposures[$company->id] = new CreditExposureData(
                $company->credit_limit_cents,
                (int) $unbilledCents->get($company->id, 0) + (int) $unpaidCents->get($company->id, 0),
            );
        }

        return $exposures;
    }
}
