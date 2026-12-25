<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToVendor
{
    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * Limit the query to one vendor. Every tenant-facing list must apply this.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function forVendor(Builder $query, int $vendorId): void
    {
        $query->where($this->qualifyColumn('vendor_id'), $vendorId);
    }
}
