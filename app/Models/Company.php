<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $tax_id
 * @property array{street: string, city: string, postal_code: string, country: string} $billing_address_json
 * @property string $currency
 * @property int $credit_limit_cents
 * @property bool $auto_approve_within_credit
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'name',
    'tax_id',
    'billing_address_json',
    'currency',
    'credit_limit_cents',
    'auto_approve_within_credit',
    'is_active',
])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Whether amounts in the company's currency exist, which fixes that currency (ADR-010).
     */
    public function hasTraded(): bool
    {
        return $this->quotes()->exists() || $this->orders()->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_address_json' => 'array',
            'credit_limit_cents' => 'integer',
            'auto_approve_within_credit' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
