<?php

declare(strict_types=1);

namespace App\Http\Requests\Quotes;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class IndexQuotesRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('viewAny', Quote::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(QuoteStatus::class)],
            'vendor_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:200'],
        ];
    }
}
