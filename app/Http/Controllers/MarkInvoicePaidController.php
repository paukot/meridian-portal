<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Invoices\MarkInvoicePaidAction;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class MarkInvoicePaidController extends Controller
{
    public function __invoke(Invoice $invoice, #[CurrentUser] User $user, MarkInvoicePaidAction $action): RedirectResponse
    {
        Gate::authorize('markPaid', $invoice);

        $invoice = $action->execute($user, $invoice);

        return back(303)->with('success', "Invoice {$invoice->invoice_number} marked as paid.");
    }
}
