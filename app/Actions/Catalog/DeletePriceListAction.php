<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\PriceList;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class DeletePriceListAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function execute(User $actor, PriceList $priceList): void
    {
        DB::transaction(function () use ($actor, $priceList): void {
            $this->auditLogger->record(
                'price_list.deleted',
                $priceList,
                $actor,
                $priceList->only(['name', 'company_id', 'valid_from', 'valid_until', 'is_active']),
            );

            $priceList->delete();
        });
    }
}
