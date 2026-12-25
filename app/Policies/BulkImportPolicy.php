<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\BulkImport;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;
use Illuminate\Auth\Access\Response;

/**
 * Imports belong to the buyer company. Other roles never reach them, so they get a 403 for every ID.
 */
class BulkImportPolicy
{
    use AuthorizesByRole;

    public function viewAny(User $user): Response
    {
        return $this->allowRoles($user, UserRole::Buyer);
    }

    public function create(User $user): Response
    {
        return $this->allowRoles($user, UserRole::Buyer);
    }

    public function view(User $user, BulkImport $bulkImport): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $bulkImport), $user, UserRole::Buyer);
    }

    public function convert(User $user, BulkImport $bulkImport): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $bulkImport), $user, UserRole::Buyer);
    }

    private function isVisible(User $user, BulkImport $bulkImport): bool
    {
        return $user->role !== UserRole::Buyer || $user->company_id === $bulkImport->company_id;
    }
}
