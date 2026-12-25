<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Data\UserData;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpsertUserAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Stores only the tenant that belongs to the role: a company for buyers, a vendor for vendor
     * managers, neither for finance admins.
     *
     * @param  User|null  $actor  Null when an operator creates an account on the command line.
     *
     * @throws ValidationException when admins would lock themselves out.
     */
    public function execute(?User $actor, UserData $data, ?User $user = null): User
    {
        if ($user?->is($actor) && (! $data->isActive || $data->role !== $actor?->role)) {
            throw ValidationException::withMessages([
                $data->isActive ? 'role' : 'is_active' => 'You cannot change your own role or deactivate yourself.',
            ]);
        }

        $account = DB::transaction(function () use ($actor, $data, $user): User {
            $user ??= new User;

            $user->forceFill([
                'name' => $data->name,
                'email' => $data->email,
                'role' => $data->role,
                'company_id' => $data->role === UserRole::Buyer ? $data->companyId : null,
                'vendor_id' => $data->role === UserRole::VendorManager ? $data->vendorId : null,
                'is_active' => $data->isActive,
            ]);

            if ($data->password !== null) {
                $user->password = $data->password;
            }

            $this->auditLogger->saveAndRecord($user, $actor);

            return $user;
        });

        // The signed-in model keeps the old password hash, which would end the admin's own session.
        if ($actor !== null && $account->is($actor)) {
            $actor->refresh();
        }

        return $account;
    }
}
