<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CancelOrderRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('cancel', $this->route('order'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'cancellation_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function reason(): ?string
    {
        return $this->filled('cancellation_reason') ? $this->string('cancellation_reason')->toString() : null;
    }
}
