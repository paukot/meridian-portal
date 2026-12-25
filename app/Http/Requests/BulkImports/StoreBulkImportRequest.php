<?php

declare(strict_types=1);

namespace App\Http\Requests\BulkImports;

use App\Models\BulkImport;
use App\Models\Vendor;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreBulkImportRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('create', BulkImport::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer', Rule::exists('vendors', 'id')],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.max' => 'The file must not be larger than 5 MB.',
            'file.uploaded' => 'The file could not be uploaded. It must not be larger than 5 MB.',
            'file.mimes' => 'Choose a CSV file.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['vendor_id' => 'vendor'];
    }

    public function vendor(): Vendor
    {
        return Vendor::query()->findOrFail($this->integer('vendor_id'));
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->validated('file');
    }
}
