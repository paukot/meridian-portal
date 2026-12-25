<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $tax_id
 * @property string $currency
 * @property int $default_tax_rate_bps
 * @property int $default_payment_terms_days
 * @property array{street: string, city: string, postal_code: string, country: string} $billing_address_json
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'name',
    'slug',
    'tax_id',
    'currency',
    'default_tax_rate_bps',
    'default_payment_terms_days',
    'billing_address_json',
    'is_active',
])]
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory;

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_tax_rate_bps' => 'integer',
            'default_payment_terms_days' => 'integer',
            'billing_address_json' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
