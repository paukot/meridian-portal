<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Data\VendorData;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpsertVendorAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @throws ValidationException when the currency changes after products were priced in it.
     */
    public function execute(User $actor, VendorData $data, ?Vendor $vendor = null): Vendor
    {
        return DB::transaction(function () use ($actor, $data, $vendor): Vendor {
            $vendor = $vendor === null
                ? new Vendor
                : Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

            if ($vendor->exists && $vendor->currency !== $data->currency && $vendor->products()->exists()) {
                throw ValidationException::withMessages([
                    'currency' => 'The currency cannot change once the vendor has products.',
                ]);
            }

            $vendor->fill([
                'name' => $data->name,
                'slug' => $data->slug,
                'tax_id' => $data->taxId,
                'currency' => $data->currency,
                'default_tax_rate_bps' => $data->taxRateBps,
                'default_payment_terms_days' => $data->paymentTermsDays,
                'billing_address_json' => $data->billingAddress,
                'is_active' => $data->isActive,
            ]);

            $this->auditLogger->saveAndRecord($vendor, $actor);

            return $vendor;
        });
    }
}
