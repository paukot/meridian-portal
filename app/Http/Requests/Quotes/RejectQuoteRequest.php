<?php

declare(strict_types=1);

namespace App\Http\Requests\Quotes;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RejectQuoteRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('reject', $this->route('quote'));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return non-empty-string
     */
    public function reason(): string
    {
        /** @var non-empty-string $reason */
        $reason = $this->validated('rejection_reason');

        return $reason;
    }
}
