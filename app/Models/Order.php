<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BelongsToVendor;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\SearchesDocuments;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $number
 * @property int|null $quote_id
 * @property int $company_id
 * @property int $vendor_id
 * @property string|null $idempotency_key
 * @property int $placed_by
 * @property int|null $confirmed_by
 * @property OrderStatus $status
 * @property string $currency
 * @property int $tax_rate_bps
 * @property int $subtotal_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property string|null $notes
 * @property string|null $cancellation_reason
 * @property CarbonInterface|null $confirmed_at
 * @property CarbonInterface|null $fulfilled_at
 * @property CarbonInterface|null $cancelled_at
 * @property CarbonInterface|null $expired_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $hold_expires_at Only present after withHoldExpiry().
 * @property-read Company $company
 * @property-read Vendor $vendor
 * @property-read Collection<int, OrderItem> $items
 * @property-read Quote|null $quote
 * @property-read Invoice|null $invoice
 * @property-read Collection<int, Shipment> $shipments
 * @property-read Collection<int, StockReservation> $stockReservations
 * @property-read User $placedBy
 * @property-read User|null $confirmedBy
 */
#[Fillable([
    'number',
    'quote_id',
    'company_id',
    'vendor_id',
    'idempotency_key',
    'placed_by',
    'confirmed_by',
    'status',
    'currency',
    'tax_rate_bps',
    'subtotal_cents',
    'tax_cents',
    'total_cents',
    'notes',
    'cancellation_reason',
    'confirmed_at',
    'fulfilled_at',
    'cancelled_at',
    'expired_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use BelongsToCompany, BelongsToVendor, HasAuditTrail, HasFactory, SearchesDocuments;

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * @return HasMany<Shipment, $this>
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /**
     * @return HasMany<StockReservation, $this>
     */
    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * Orders the user may see in lists. OrderPolicy::view applies the same rule to one order.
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
     * Load `hold_expires_at`: when an unconfirmed order loses its stock. Null for other orders.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withHoldExpiry(Builder $query): void
    {
        $query->withMin([
            'stockReservations as hold_expires_at' => fn (Builder $reservations) => $reservations
                ->where('status', ReservationStatus::Active),
        ], 'expires_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'tax_rate_bps' => 'integer',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'confirmed_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
            'hold_expires_at' => 'datetime',
        ];
    }
}
