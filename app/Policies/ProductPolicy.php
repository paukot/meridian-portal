<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;
use Illuminate\Auth\Access\Response;

/**
 * Buyers see active products of active vendors that trade in their company's currency.
 */
class ProductPolicy
{
    use AuthorizesByRole;

    public function viewAny(User $user): Response
    {
        return $this->allowRoles($user, UserRole::Buyer, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function create(User $user): Response
    {
        return $this->allowRoles($user, UserRole::VendorManager);
    }

    public function view(User $user, Product $product): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $product), $user, UserRole::Buyer, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function update(User $user, Product $product): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $product), $user, UserRole::VendorManager);
    }

    public function delete(User $user, Product $product): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $product), $user, UserRole::VendorManager);
    }

    public function adjustStock(User $user, Product $product): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $product), $user, UserRole::VendorManager);
    }

    public function syncTiers(User $user, Product $product): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $product), $user, UserRole::VendorManager);
    }

    private function isVisible(User $user, Product $product): bool
    {
        return match ($user->role) {
            UserRole::Buyer => $this->isInCatalogOf($user, $product),
            UserRole::VendorManager => $user->vendor_id === $product->vendor_id,
            UserRole::FinanceAdmin => true,
        };
    }

    private function isInCatalogOf(User $buyer, Product $product): bool
    {
        return $product->is_active
            && $product->vendor->is_active
            && $product->vendor->currency === $buyer->company?->currency;
    }
}
