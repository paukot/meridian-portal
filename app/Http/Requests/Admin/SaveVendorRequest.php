<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Data\VendorData;
use App\Http\Requests\Admin\Concerns\ValidatesOrganisation;
use App\Models\Vendor;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveVendorRequest extends FormRequest
{
    use ValidatesOrganisation;

    public function authorize(): Response
    {
        $vendor = $this->vendor();

        return $vendor === null
            ? Gate::inspect('create', Vendor::class)
            : Gate::inspect('update', $vendor);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->organisationRules('vendors', $this->vendor()?->id),
            'slug' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('vendors')->ignore($this->vendor())],
            'default_tax_rate_bps' => ['required', 'integer', 'between:0,10000'],
            'default_payment_terms_days' => ['required', 'integer', 'between:1,365'],
        ];
    }

    public function toData(): VendorData
    {
        return new VendorData(
            name: $this->string('name')->toString(),
            slug: $this->string('slug')->toString(),
            taxId: $this->string('tax_id')->toString(),
            currency: $this->string('currency')->toString(),
            taxRateBps: $this->integer('default_tax_rate_bps'),
            paymentTermsDays: $this->integer('default_payment_terms_days'),
            billingAddress: $this->billingAddress(),
            isActive: $this->boolean('is_active'),
        );
    }

    private function vendor(): ?Vendor
    {
        $vendor = $this->route('vendor');

        return $vendor instanceof Vendor ? $vendor : null;
    }
}
