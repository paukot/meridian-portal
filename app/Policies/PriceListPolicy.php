<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\PriceList;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;
use Illuminate\Auth\Access\Response;

/**
 * Price lists belong to the vendor. Other roles never reach them, so they get a 403 for every ID.
 */
class PriceListPolicy
{
    use AuthorizesByRole;

    public function viewAny(User $user): Response
    {
        return $this->allowRoles($user, UserRole::VendorManager);
    }

    public function create(User $user): Response
    {
        return $this->allowRoles($user, UserRole::VendorManager);
    }

    public function view(User $user, PriceList $priceList): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $priceList), $user, UserRole::VendorManager);
    }

    public function update(User $user, PriceList $priceList): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $priceList), $user, UserRole::VendorManager);
    }

    public function delete(User $user, PriceList $priceList): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $priceList), $user, UserRole::VendorManager);
    }

    private function isVisible(User $user, PriceList $priceList): bool
    {
        return $user->role !== UserRole::VendorManager || $user->vendor_id === $priceList->vendor_id;
    }
}
