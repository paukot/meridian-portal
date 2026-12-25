<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonInterface;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $number
 * @property int $company_id
 * @property int $vendor_id
 * @property int $created_by
 * @property int|null $reviewed_by
 * @property QuoteStatus $status
 * @property string $currency
 * @property int $tax_rate_bps
 * @property int $subtotal_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property string|null $notes
 * @property string|null $rejection_reason
 * @property bool $auto_approved
 * @property CarbonInterface|null $submitted_at
 * @property CarbonInterface|null $reviewed_at
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Company $company
 * @property-read Vendor $vendor
 * @property-read Collection<int, QuoteItem> $items
 * @property-read Order|null $order
 * @property-read User $creator
 * @property-read User|null $reviewer
 */
#[Fillable([
    'number',
    'company_id',
    'vendor_id',
    'created_by',
    'reviewed_by',
    'status',
    'currency',
    'tax_rate_bps',
    'subtotal_cents',
    'tax_cents',
    'total_cents',
    'notes',
    'rejection_reason',
    'auto_approved',
    'submitted_at',
    'reviewed_at',
    'expires_at',
])]
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use BelongsToCompany, BelongsToVendor, HasFactory;

    /**
     * @return HasMany<QuoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class);
    }

    /**
     * @return HasOne<Order, $this>
     */
    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'tax_rate_bps' => 'integer',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'auto_approved' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
