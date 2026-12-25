<?php

declare(strict_types=1);

namespace App\Http\Requests\Quotes;

use App\Data\QuoteDraftData;
use App\Models\Quote;
use App\Models\Vendor;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveQuoteRequest extends FormRequest
{
    public function authorize(): Response
    {
        $quote = $this->route('quote');

        return $quote instanceof Quote
            ? Gate::inspect('update', $quote)
            : Gate::inspect('create', Quote::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => [
                $this->route('quote') instanceof Quote ? 'exclude' : 'required', 'integer',
                Rule::exists('vendors', 'id'),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'list', 'max:1000'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['items.required' => 'Add at least one product.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'vendor_id' => 'vendor',
            'items.*.product_id' => 'product',
            'items.*.quantity' => 'quantity',
        ];
    }

    public function vendor(): Vendor
    {
        return Vendor::query()->findOrFail($this->integer('vendor_id'));
    }

    public function toData(): QuoteDraftData
    {
        /** @var list<array{product_id: int|string, quantity: int|string}> $items */
        $items = $this->validated('items');

        $quantities = [];

        foreach ($items as $item) {
            $quantities[(int) $item['product_id']] = (int) $item['quantity'];
        }

        return new QuoteDraftData(
            quantities: $quantities,
            notes: $this->filled('notes') ? $this->string('notes')->toString() : null,
        );
    }
}
