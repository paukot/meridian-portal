<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Http\Requests\Concerns\RequestsLines;
use App\Models\Order;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    use RequestsLines;

    public function authorize(): Response
    {
        return Gate::inspect('create', Order::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer', Rule::exists('vendors', 'id')],
            ...$this->lineRules(),
        ];
    }
}
