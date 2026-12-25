<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonInterface;
use Database\Factories\PriceListFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A vendor's contract prices for one buyer company.
 *
 * @property int $id
 * @property int $vendor_id
 * @property int $company_id
 * @property string $name
 * @property CarbonInterface $valid_from
 * @property CarbonInterface|null $valid_until
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Company $company
 * @property-read Vendor $vendor
 * @property-read Collection<int, PriceListItem> $items
 */
#[Fillable([
    'vendor_id',
    'company_id',
    'name',
    'valid_from',
    'valid_until',
    'is_active',
])]
class PriceList extends Model
{
    /** @use HasFactory<PriceListFactory> */
    use BelongsToCompany, BelongsToVendor, HasFactory;

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
