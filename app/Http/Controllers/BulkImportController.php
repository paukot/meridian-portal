<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BulkImports\InitiateBulkImportAction;
use App\Enums\BulkImportRowStatus;
use App\Http\Requests\BulkImports\ShowBulkImportRequest;
use App\Http\Requests\BulkImports\StoreBulkImportRequest;
use App\Models\BulkImport;
use App\Models\BulkImportRow;
use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BuyerCatalog;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BulkImportController extends Controller
{
    public function index(#[CurrentUser] User $user, BuyerCatalog $catalog): Response
    {
        Gate::authorize('viewAny', BulkImport::class);

        $company = Company::query()->findOrFail($user->company_id);

        return Inertia::render('BulkImports/Index', [
            'vendors' => $catalog->vendors($company)->map(fn (Vendor $vendor): array => $vendor->only(['id', 'name'])),
            'maxRows' => config()->integer('meridian.bulk_import_max_rows'),
            'imports' => BulkImport::query()
                ->forCompany($company->id)
                ->with(['vendor', 'uploader', 'resultingQuote'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(25)
                ->through(fn (BulkImport $import): array => [
                    ...$import->only(['id', 'original_filename', 'status', 'total_rows', 'valid_rows', 'failed_rows']),
                    'vendor' => $import->vendor->only(['id', 'name']),
                    'uploaded_by' => $import->uploader->name,
                    'quote' => $import->resultingQuote?->only(['id', 'number']),
                    'created_at' => $import->created_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(StoreBulkImportRequest $request, #[CurrentUser] User $user, InitiateBulkImportAction $action): RedirectResponse
    {
        $upload = $request->upload();
        $import = $action->execute(
            $user,
            Company::query()->findOrFail($user->company_id),
            $request->vendor(),
            $upload->getPathname(),
            $upload->getClientOriginalName(),
        );

        return redirect()->route('bulk-imports.show', $import);
    }

    public function show(ShowBulkImportRequest $request, BulkImport $bulkImport): Response
    {
        $status = $request->enum('status', BulkImportRowStatus::class);
        $bulkImport->load(['vendor', 'uploader', 'resultingQuote']);

        return Inertia::render('BulkImports/Show', [
            'bulkImport' => fn (): array => [
                ...$bulkImport->only(['id', 'original_filename', 'status', 'total_rows']),
                ...$bulkImport->rowCounts(),
                'vendor' => $bulkImport->vendor->only(['id', 'name']),
                'uploaded_by' => $bulkImport->uploader->name,
                'created_at' => $bulkImport->created_at?->toIso8601String(),
                'quote' => $bulkImport->resultingQuote?->only(['id', 'number']),
            ],
            'rows' => fn () => $bulkImport->rows()
                ->when($status, fn (Builder $query, BulkImportRowStatus $status) => $query->where('status', $status))
                ->orderBy('row_number')
                ->paginate(50)
                ->withQueryString()
                ->through(fn (BulkImportRow $row): array => $row->only([
                    'id', 'row_number', 'raw_sku', 'raw_quantity', 'raw_notes', 'status', 'error_message',
                ])),
            'filters' => ['status' => $status?->value],
            'maxQuoteLines' => config()->integer('meridian.max_lines'),
        ]);
    }
}
