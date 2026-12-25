<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PricingSource;
use Carbon\CarbonInterface;
use Database\Factories\QuoteItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $quote_id
 * @property int $product_id
 * @property string $sku_snapshot
 * @property string $name_snapshot
 * @property int $quantity
 * @property int $unit_price_cents
 * @property PricingSource $pricing_source
 * @property int|null $applied_rule_id
 * @property int $line_total_cents
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Quote $quote
 * @property-read Product $product
 */
#[Fillable([
    'quote_id',
    'product_id',
    'sku_snapshot',
    'name_snapshot',
    'quantity',
    'unit_price_cents',
    'pricing_source',
    'applied_rule_id',
    'line_total_cents',
])]
class QuoteItem extends Model
{
    /** @use HasFactory<QuoteItemFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_cents' => 'integer',
            'pricing_source' => PricingSource::class,
            'line_total_cents' => 'integer',
        ];
    }
}
