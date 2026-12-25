<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Invoices\VoidInvoiceAction;
use App\Http\Requests\Invoices\VoidInvoiceRequest;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

class VoidInvoiceController extends Controller
{
    public function __invoke(VoidInvoiceRequest $request, Invoice $invoice, #[CurrentUser] User $user, VoidInvoiceAction $action): RedirectResponse
    {
        $invoice = $action->execute($user, $invoice, $request->reason());

        return back(303)->with('success', "Invoice {$invoice->invoice_number} voided.");
    }
}
