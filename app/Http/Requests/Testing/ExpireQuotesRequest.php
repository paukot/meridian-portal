<?php

declare(strict_types=1);

namespace App\Http\Requests\Testing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ExpireQuotesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['quote_id' => ['nullable', 'integer']];
    }

    public function quoteId(): ?int
    {
        return $this->filled('quote_id') ? $this->integer('quote_id') : null;
    }
}
