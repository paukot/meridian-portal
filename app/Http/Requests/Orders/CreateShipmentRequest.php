<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Data\ShipmentData;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CreateShipmentRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('ship', $this->route('order'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'max:'.config()->integer('meridian.max_lines')],
            'items.*.order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,1000000'],
            'carrier' => ['nullable', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['items.required' => 'Enter a quantity for at least one product.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items.*.order_item_id' => 'product',
            'items.*.quantity' => 'quantity',
        ];
    }

    public function toData(): ShipmentData
    {
        /** @var list<array{order_item_id: int|string, quantity: int|string}> $items */
        $items = $this->validated('items');

        $quantities = [];

        foreach ($items as $item) {
            $quantities[(int) $item['order_item_id']] = (int) $item['quantity'];
        }

        return new ShipmentData(
            quantities: $quantities,
            carrier: $this->text('carrier'),
            trackingNumber: $this->text('tracking_number'),
            notes: $this->text('notes'),
        );
    }

    private function text(string $field): ?string
    {
        return $this->filled($field) ? $this->string($field)->toString() : null;
    }
}
