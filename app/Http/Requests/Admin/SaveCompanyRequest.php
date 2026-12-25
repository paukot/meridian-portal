<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Data\CompanyData;
use App\Http\Requests\Admin\Concerns\ValidatesOrganisation;
use App\Models\Company;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveCompanyRequest extends FormRequest
{
    use ValidatesOrganisation;

    public function authorize(): Response
    {
        $company = $this->company();

        return $company === null
            ? Gate::inspect('create', Company::class)
            : Gate::inspect('update', $company);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->organisationRules('companies', $this->company()?->id),
            'credit_limit_cents' => ['required', 'integer', 'between:0,99999999999999'],
            'auto_approve_within_credit' => ['required', 'boolean'],
        ];
    }

    public function toData(): CompanyData
    {
        return new CompanyData(
            name: $this->string('name')->toString(),
            taxId: $this->string('tax_id')->toString(),
            currency: $this->string('currency')->toString(),
            creditLimitCents: $this->integer('credit_limit_cents'),
            autoApproveWithinCredit: $this->boolean('auto_approve_within_credit'),
            billingAddress: $this->billingAddress(),
            isActive: $this->boolean('is_active'),
        );
    }

    private function company(): ?Company
    {
        $company = $this->route('company');

        return $company instanceof Company ? $company : null;
    }
}
