<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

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
 * @property-read Collection<int, AuditLog> $auditLogs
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
     * @return MorphMany<AuditLog, $this>
     */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    /**
     * @throws InvalidStateTransitionException
     */
    public function ensureDraft(): void
    {
        if ($this->status !== QuoteStatus::Draft) {
            throw new InvalidStateTransitionException('Only draft quotes can be changed or deleted.');
        }
    }

    /**
     * When a quote approved now stops being valid.
     */
    public static function validityEnd(): CarbonImmutable
    {
        return CarbonImmutable::now()->addDays(config()->integer('meridian.quote_validity_days'));
    }

    /**
     * What the buyer can edit in a draft and what it costs, for the audit log. Reads the lines fresh.
     *
     * @return array{notes: string|null, tax_rate_bps: int, subtotal_cents: int, tax_cents: int, total_cents: int, items: list<array<string, mixed>>}
     */
    public function draftSnapshot(): array
    {
        $items = $this->items()->orderBy('sku_snapshot')->get()
            ->map(fn (QuoteItem $item): array => [
                'sku' => $item->sku_snapshot,
                'quantity' => $item->quantity,
                'unit_price_cents' => $item->unit_price_cents,
                'pricing_source' => $item->pricing_source->value,
            ]);

        return [
            'notes' => $this->notes,
            'tax_rate_bps' => $this->tax_rate_bps,
            'subtotal_cents' => $this->subtotal_cents,
            'tax_cents' => $this->tax_cents,
            'total_cents' => $this->total_cents,
            'items' => array_values($items->all()),
        ];
    }

    /**
     * Quotes the user may see in lists. QuotePolicy::view applies the same rule to one quote.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Buyer => $query->forCompany((int) $user->company_id),
            UserRole::VendorManager => $query
                ->forVendor((int) $user->vendor_id)
                ->where($this->qualifyColumn('status'), '!=', QuoteStatus::Draft),
            UserRole::FinanceAdmin => $query,
        };
    }

    /**
     * Match part of the quote number or the notes, which hold the buyer's PO reference, ignoring case.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $pattern = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->whereLike($this->qualifyColumn('number'), $pattern)
            ->orWhereLike($this->qualifyColumn('notes'), $pattern));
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
