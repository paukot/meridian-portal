<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;
use Illuminate\Auth\Access\Response;

/**
 * Checks who may act. Whether the current status allows it is checked by the Action, which answers 409.
 */
class OrderPolicy
{
    use AuthorizesByRole;

    public function viewAny(User $user): Response
    {
        return $this->allowRoles($user, UserRole::Buyer, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function create(User $user): Response
    {
        return $this->allowRoles($user, UserRole::Buyer);
    }

    public function view(User $user, Order $order): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $order), $user, UserRole::Buyer, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function confirm(User $user, Order $order): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $order), $user, UserRole::VendorManager);
    }

    public function ship(User $user, Order $order): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $order), $user, UserRole::VendorManager);
    }

    public function cancel(User $user, Order $order): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $order), $user, UserRole::Buyer, UserRole::VendorManager);
    }

    private function isVisible(User $user, Order $order): bool
    {
        return $this->sharesTenant($user, $order->company_id, $order->vendor_id);
    }
}
