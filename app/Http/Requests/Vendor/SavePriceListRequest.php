<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Data\PriceListData;
use App\Models\Company;
use App\Models\PriceList;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SavePriceListRequest extends FormRequest
{
    public function authorize(): Response
    {
        $priceList = $this->priceList();

        return $priceList === null
            ? Gate::inspect('create', PriceList::class)
            : Gate::inspect('update', $priceList);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company_id' => [
                $this->priceList() === null ? 'required' : 'exclude', 'integer',
                Rule::exists('companies', 'id')
                    ->where('is_active', true)
                    ->where('currency', $this->user()?->vendor?->currency),
            ],
            'name' => ['required', 'string', 'max:160'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'is_active' => ['required', 'boolean'],
            'items' => ['present', 'array', 'list', 'max:1000'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.unit_price_cents' => ['required', 'integer', 'between:1,99999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company_id' => 'company',
            'items.*.product_id' => 'product',
            'items.*.unit_price_cents' => 'contract price',
        ];
    }

    public function company(): Company
    {
        return Company::query()->findOrFail($this->integer('company_id'));
    }

    /**
     * Whole days in UTC: the list applies from the start of the first day to the end of the last.
     */
    public function toData(): PriceListData
    {
        /** @var list<array{product_id: int|string, unit_price_cents: int|string}> $items */
        $items = $this->validated('items');

        $unitPrices = [];

        foreach ($items as $item) {
            $unitPrices[(int) $item['product_id']] = (int) $item['unit_price_cents'];
        }

        return new PriceListData(
            name: $this->string('name')->toString(),
            validFrom: CarbonImmutable::parse($this->string('valid_from')->toString(), 'UTC')->startOfDay(),
            validUntil: $this->filled('valid_until')
                ? CarbonImmutable::parse($this->string('valid_until')->toString(), 'UTC')->endOfDay()->startOfSecond()
                : null,
            isActive: $this->boolean('is_active'),
            unitPrices: $unitPrices,
        );
    }

    private function priceList(): ?PriceList
    {
        $priceList = $this->route('priceList');

        return $priceList instanceof PriceList ? $priceList : null;
    }
}
