<?php

declare(strict_types=1);

namespace App\Http\Requests\Invoices;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class VoidInvoiceRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('void', $this->route('invoice'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'void_reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['void_reason' => 'reason'];
    }

    public function reason(): string
    {
        return $this->string('void_reason')->toString();
    }
}
