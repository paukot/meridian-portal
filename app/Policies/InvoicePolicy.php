<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Invoice;
use App\Models\User;
use App\Policies\Concerns\AuthorizesByRole;
use Illuminate\Auth\Access\Response;

/**
 * Checks who may act. Whether the current status allows it is checked by the Action, which answers 409.
 */
class InvoicePolicy
{
    use AuthorizesByRole;

    public function viewAny(User $user): Response
    {
        return $this->allowRoles($user, UserRole::Buyer, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function view(User $user, Invoice $invoice): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $invoice), $user, UserRole::Buyer, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function download(User $user, Invoice $invoice): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $invoice), $user, UserRole::Buyer, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function markPaid(User $user, Invoice $invoice): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $invoice), $user, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    public function void(User $user, Invoice $invoice): Response
    {
        return $this->allowRolesWhenVisible($this->isVisible($user, $invoice), $user, UserRole::VendorManager, UserRole::FinanceAdmin);
    }

    private function isVisible(User $user, Invoice $invoice): bool
    {
        return $this->sharesTenant($user, $invoice->company_id, $invoice->vendor_id);
    }
}
