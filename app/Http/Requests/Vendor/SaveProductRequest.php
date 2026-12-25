<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Data\ProductData;
use App\Models\Product;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveProductRequest extends FormRequest
{
    public function authorize(): Response
    {
        $product = $this->product();

        return $product === null
            ? Gate::inspect('create', Product::class)
            : Gate::inspect('update', $product);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sku' => [
                'required', 'string', 'max:64', 'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/',
                Rule::unique('products')->where('vendor_id', $this->user()?->vendor_id)->ignore($this->product()),
            ],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'base_price_cents' => ['required', 'integer', 'between:1,99999999999'],
            'is_active' => ['required', 'boolean'],
            'stock_on_hand' => [$this->product() === null ? 'required' : 'exclude', 'integer', 'between:0,1000000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['sku.regex' => 'Use letters, numbers, dots, slashes, dashes and underscores only.'];
    }

    public function toData(): ProductData
    {
        return new ProductData(
            sku: $this->string('sku')->toString(),
            name: $this->string('name')->toString(),
            description: $this->filled('description') ? $this->string('description')->toString() : null,
            basePriceCents: $this->integer('base_price_cents'),
            isActive: $this->boolean('is_active'),
        );
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => Str::upper(trim($this->input('sku')))]);
        }
    }

    private function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }
}
