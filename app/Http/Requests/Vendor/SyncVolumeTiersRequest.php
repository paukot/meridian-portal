<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SyncVolumeTiersRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('syncTiers', $this->route('product'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'tiers' => ['present', 'array', 'list', 'max:20'],
            'tiers.*.min_quantity' => ['required', 'integer', 'between:2,1000000000', 'distinct'],
            'tiers.*.discount_bps' => ['required', 'integer', 'between:1,9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tiers.*.min_quantity' => 'minimum quantity', 'tiers.*.discount_bps' => 'discount'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['tiers.*.discount_bps.between' => 'The discount must be above 0% and below 100%.'];
    }

    /**
     * @return array<int, int> Discount in basis points, keyed by minimum quantity.
     */
    public function discounts(): array
    {
        /** @var list<array{min_quantity: int|string, discount_bps: int|string}> $tiers */
        $tiers = $this->validated('tiers');

        $discounts = [];

        foreach ($tiers as $tier) {
            $discounts[(int) $tier['min_quantity']] = (int) $tier['discount_bps'];
        }

        return $discounts;
    }
}
