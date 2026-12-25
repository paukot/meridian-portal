<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToCompany
{
    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Limit the query to one company. Every tenant-facing list must apply this.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function forCompany(Builder $query, int $companyId): void
    {
        $query->where($this->qualifyColumn('company_id'), $companyId);
    }
}
