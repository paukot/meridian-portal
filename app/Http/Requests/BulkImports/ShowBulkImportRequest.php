<?php

declare(strict_types=1);

namespace App\Http\Requests\BulkImports;

use App\Enums\BulkImportRowStatus;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ShowBulkImportRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('view', $this->route('bulkImport'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(BulkImportRowStatus::class)],
        ];
    }
}
