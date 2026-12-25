<?php

declare(strict_types=1);

namespace App\Http\Requests\Quotes;

use App\Http\Requests\Concerns\RequestsLines;
use App\Models\Quote;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveQuoteRequest extends FormRequest
{
    use RequestsLines;

    public function authorize(): Response
    {
        $quote = $this->route('quote');

        return $quote instanceof Quote
            ? Gate::inspect('update', $quote)
            : Gate::inspect('create', Quote::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => [
                $this->route('quote') instanceof Quote ? 'exclude' : 'required', 'integer',
                Rule::exists('vendors', 'id'),
            ],
            ...$this->lineRules(),
        ];
    }
}
