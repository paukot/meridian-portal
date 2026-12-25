<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Data\CompanyData;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpsertCompanyAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @throws ValidationException when the currency changes after the company started trading.
     */
    public function execute(User $actor, CompanyData $data, ?Company $company = null): Company
    {
        return DB::transaction(function () use ($actor, $data, $company): Company {
            $company = $company === null
                ? new Company
                : Company::query()->lockForUpdate()->findOrFail($company->id);

            if ($company->exists && $company->currency !== $data->currency && $company->hasTraded()) {
                throw ValidationException::withMessages([
                    'currency' => 'The currency cannot change once the company has quotes or orders.',
                ]);
            }

            $company->fill([
                'name' => $data->name,
                'tax_id' => $data->taxId,
                'currency' => $data->currency,
                'credit_limit_cents' => $data->creditLimitCents,
                'auto_approve_within_credit' => $data->autoApproveWithinCredit,
                'billing_address_json' => $data->billingAddress,
                'is_active' => $data->isActive,
            ]);

            $this->auditLogger->saveAndRecord($company, $actor);

            return $company;
        });
    }
}
