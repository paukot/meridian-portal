<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\BasePortalSeeder;

it('creates the same fixed accounts however often it runs', function (): void {
    $this->seed(BasePortalSeeder::class);
    $this->seed(BasePortalSeeder::class);

    expect(Vendor::query()->count())->toBe(1)
        ->and(Company::query()->count())->toBe(2)
        ->and(User::query()->orderBy('email')->pluck('email')->all())->toBe([
            'buyer-a@acme.test',
            'buyer-b@globex.test',
            'finance@meridian.test',
            'manager@apex-supply.test',
        ]);
});
