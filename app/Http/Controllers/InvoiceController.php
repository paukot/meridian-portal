<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Http\Requests\Invoices\IndexInvoicesRequest;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function index(IndexInvoicesRequest $request, #[CurrentUser] User $user): Response
    {
        $status = $request->enum('status', InvoiceStatus::class);
        $search = $request->string('search')->trim()->toString();

        return Inertia::render('Invoices/Index', [
            'invoices' => Invoice::query()
                ->visibleTo($user)
                ->with(['company', 'vendor', 'order'])
                ->when($status, fn (Builder $query, InvoiceStatus $status) => $query->where('status', $status))
                ->when($search !== '', fn (Builder $query) => $query->search($search))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Invoice $invoice): array => [
                    ...$invoice->only(['id', 'invoice_number', 'status', 'currency', 'total_cents']),
                    'company' => $invoice->company->only(['id', 'name']),
                    'vendor' => $invoice->vendor->only(['id', 'name']),
                    'order' => $invoice->order->only(['id', 'number']),
                    'issued_at' => $invoice->issued_at?->toIso8601String(),
                    'due_at' => $invoice->due_at?->toIso8601String(),
                ]),
            'filters' => ['status' => $status?->value, 'search' => $search],
        ]);
    }

    public function show(Invoice $invoice, #[CurrentUser] User $user): Response
    {
        Gate::authorize('view', $invoice);

        return Inertia::render('Invoices/Show', [
            'invoice' => fn (): array => $this->invoiceDetails($invoice),
            'can' => fn (): array => [
                'markPaid' => $invoice->status->canTransitionTo(InvoiceStatus::Paid) && $user->can('markPaid', $invoice),
                'void' => $invoice->status->canTransitionTo(InvoiceStatus::Void) && $user->can('void', $invoice),
            ],
            'timeline' => fn (): array => $invoice->timeline(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceDetails(Invoice $invoice): array
    {
        $invoice->loadMissing(['company', 'vendor', 'order.placedBy']);

        return [
            ...$invoice->only([
                'id', 'invoice_number', 'status', 'currency', 'tax_rate_bps', 'subtotal_cents', 'tax_cents',
                'total_cents', 'void_reason',
            ]),
            'has_pdf' => $invoice->pdf_path !== null,
            'company' => $invoice->company->only(['id', 'name', 'tax_id']),
            'vendor' => $invoice->vendor->only(['id', 'name', 'tax_id']),
            'order' => [
                ...$invoice->order->only(['id', 'number', 'status']),
                'placed_by' => $invoice->order->placedBy->name,
            ],
            'issued_at' => $invoice->issued_at?->toIso8601String(),
            'due_at' => $invoice->due_at?->toIso8601String(),
            'paid_at' => $invoice->paid_at?->toIso8601String(),
            'voided_at' => $invoice->voided_at?->toIso8601String(),
        ];
    }
}
