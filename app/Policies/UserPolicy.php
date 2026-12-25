<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DemoPersona;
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

    /**
     * Every visitor of the public demo can be a finance admin. Changing the demo accounts would close
     * one-click login for everyone else, so they stay as seeded.
     */
    public function update(User $user, User $account): Response
    {
        if (config()->boolean('meridian.demo_mode') && DemoPersona::ownsEmail($account->email)) {
            return Response::deny('Demo accounts cannot be changed. Create a new user to try this out.');
        }

        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }

    public function delete(User $user, User $account): Response
    {
        return $this->allowRoles($user, UserRole::FinanceAdmin);
    }
}
