<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Models\Quote;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;
use Illuminate\Auth\Access\Response;

/**
 * Checks who may act. Whether the current status allows it is checked by the Action, which answers 409.
 * Drafts are private to the buyer company until submitted.
 */
class QuotePolicy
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

    public function view(User $user, Quote $quote): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $quote), $user, UserRole::Buyer, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function update(User $user, Quote $quote): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $quote), $user, UserRole::Buyer);
    }

    public function delete(User $user, Quote $quote): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $quote), $user, UserRole::Buyer);
    }

    public function submit(User $user, Quote $quote): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $quote), $user, UserRole::Buyer);
    }

    public function approve(User $user, Quote $quote): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $quote), $user, UserRole::VendorManager);
    }

    public function reject(User $user, Quote $quote): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $quote), $user, UserRole::VendorManager);
    }

    public function convert(User $user, Quote $quote): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $quote), $user, UserRole::Buyer);
    }

    private function isVisible(User $user, Quote $quote): bool
    {
        if ($user->role === UserRole::VendorManager && $quote->status === QuoteStatus::Draft) {
            return false;
        }

        return $this->sharesTenant($user, $quote->company_id, $quote->vendor_id);
    }
}
