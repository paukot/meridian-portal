<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Models\Product;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class IndexCatalogRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('viewAny', Product::class);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:200'],
            'in_stock' => ['nullable', 'boolean'],
        ];
    }
}
