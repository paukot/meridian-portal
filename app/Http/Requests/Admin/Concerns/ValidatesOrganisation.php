<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Fields that vendors and buyer companies share.
 */
trait ValidatesOrganisation
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function organisationRules(string $table, ?int $ignoreId): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'tax_id' => ['required', 'string', 'max:64', Rule::unique($table)->ignore($ignoreId)],
            'currency' => ['required', Rule::in(config()->array('meridian.currencies'))],
            'billing_address' => ['required', 'array:street,city,postal_code,country'],
            'billing_address.street' => ['required', 'string', 'max:200'],
            'billing_address.city' => ['required', 'string', 'max:120'],
            'billing_address.postal_code' => ['required', 'string', 'max:20'],
            'billing_address.country' => ['required', 'string', 'regex:/^[A-Z]{2}$/'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['billing_address.country.regex' => 'Use a two-letter country code, such as US.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tax_id' => 'tax ID',
            'billing_address.street' => 'street',
            'billing_address.city' => 'city',
            'billing_address.postal_code' => 'postal code',
            'billing_address.country' => 'country',
        ];
    }

    /**
     * @return array{street: string, city: string, postal_code: string, country: string}
     */
    private function billingAddress(): array
    {
        return [
            'street' => $this->string('billing_address.street')->toString(),
            'city' => $this->string('billing_address.city')->toString(),
            'postal_code' => $this->string('billing_address.postal_code')->toString(),
            'country' => $this->string('billing_address.country')->toString(),
        ];
    }
}
