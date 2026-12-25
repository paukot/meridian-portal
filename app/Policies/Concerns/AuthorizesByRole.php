<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;

trait AuthorizesByRole
{
    /**
     * Allow when the user has one of the roles, otherwise deny with a 403.
     */
    private function allowRoles(User $user, UserRole ...$roles): Response
    {
        return in_array($user->role, $roles, true)
            ? Response::allow()
            : Response::deny('Your role does not allow this action.');
    }

    /**
     * A record the user cannot see is a 404, so its ID gives nothing away. A record they can see
     * but may not act on is a 403.
     */
    private function allowRolesWhenVisible(bool $isVisible, User $user, UserRole ...$roles): Response
    {
        return $isVisible ? $this->allowRoles($user, ...$roles) : Response::denyAsNotFound();
    }

    /**
     * Whether the record belongs to the user's own company or vendor. Finance admins see every tenant.
     */
    private function sharesTenant(User $user, int $companyId, int $vendorId): bool
    {
        return match ($user->role) {
            UserRole::Buyer => $user->company_id === $companyId,
            UserRole::VendorManager => $user->vendor_id === $vendorId,
            UserRole::FinanceAdmin => true,
        };
    }
}
