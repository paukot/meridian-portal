<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

trait SearchesDocuments
{
    /**
     * Match part of the document number or the notes, which hold the buyer's PO reference, ignoring case.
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
}
