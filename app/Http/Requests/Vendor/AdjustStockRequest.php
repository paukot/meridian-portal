<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AdjustStockRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('adjustStock', $this->route('product'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'stock_on_hand' => ['required', 'integer', 'between:0,1000000000'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
