<?php

declare(strict_types=1);

namespace App\Http\Requests\Testing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ExpireReservationsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer'],
        ];
    }

    public function productId(): ?int
    {
        return $this->filled('product_id') ? $this->integer('product_id') : null;
    }

    public function orderId(): ?int
    {
        return $this->filled('order_id') ? $this->integer('order_id') : null;
    }
}
