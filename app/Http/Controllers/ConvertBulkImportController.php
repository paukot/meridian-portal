<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BulkImports\ConvertBulkImportToQuoteAction;
use App\Models\BulkImport;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ConvertBulkImportController extends Controller
{
    public function __invoke(BulkImport $bulkImport, #[CurrentUser] User $user, ConvertBulkImportToQuoteAction $action): RedirectResponse
    {
        Gate::authorize('convert', $bulkImport);

        $quote = $action->execute($user, $bulkImport);

        return redirect()->route('quotes.show', $quote)->with('success', "Draft {$quote->number} created from the import.");
    }
}
