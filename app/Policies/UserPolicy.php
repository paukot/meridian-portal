<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;
use Illuminate\Auth\Access\Response;

class UserPolicy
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

    public function view(User $user, User $account): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }

    public function update(User $user, User $account): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }

    public function delete(User $user, User $account): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }
}
