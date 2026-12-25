<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\UserRole;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BelongsToVendor;
use App\Models\Concerns\HasAuditTrail;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $invoice_number
 * @property int $order_id
 * @property int $vendor_id
 * @property int $company_id
 * @property InvoiceStatus $status
 * @property string $currency
 * @property int $tax_rate_bps
 * @property int $subtotal_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property string|null $pdf_path
 * @property CarbonInterface|null $issued_at
 * @property CarbonInterface|null $due_at
 * @property CarbonInterface|null $paid_at
 * @property CarbonInterface|null $voided_at
 * @property string|null $void_reason
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Company $company
 * @property-read Vendor $vendor
 * @property-read Order $order
 */
#[Fillable([
    'invoice_number',
    'order_id',
    'vendor_id',
    'company_id',
    'status',
    'currency',
    'tax_rate_bps',
    'subtotal_cents',
    'tax_cents',
    'total_cents',
    'pdf_path',
    'issued_at',
    'due_at',
    'paid_at',
    'voided_at',
    'void_reason',
])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToCompany, BelongsToVendor, HasAuditTrail, HasFactory;

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Invoices the user may see in lists. InvoicePolicy::view applies the same rule to one invoice.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Buyer => $query->forCompany((int) $user->company_id),
            UserRole::VendorManager => $query->forVendor((int) $user->vendor_id),
            UserRole::FinanceAdmin => $query,
        };
    }

    /**
     * Match part of the invoice or order number, ignoring case.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $pattern = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->whereLike($this->qualifyColumn('invoice_number'), $pattern)
            ->orWhereHas('order', fn (Builder $order) => $order->whereLike('number', $pattern)));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'tax_rate_bps' => 'integer',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }
}
