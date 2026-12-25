<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Vendor;
use App\Policies\Concerns\AuthorizesByRole;
use Illuminate\Auth\Access\Response;

class VendorPolicy
{
    use AuthorizesByRole;

    public function viewAny(User $user): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }

    public function create(User $user): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }

    public function view(User $user, Vendor $vendor): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }

    public function update(User $user, Vendor $vendor): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }

    public function delete(User $user, Vendor $vendor): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }
}
