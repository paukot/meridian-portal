<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Admin\UpsertUserAction;
use App\Data\UserData;
use App\Enums\UserRole;
use App\Http\Requests\Admin\SaveUserRequest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('app:create-admin')]
#[Description('Create a finance admin, for example the first one of a real installation')]
class CreateAdminCommand extends Command
{
    /**
     * Asks for everything, so the password never reaches the shell history or the process list.
     */
    public function handle(UpsertUserAction $action): int
    {
        $input = [
            'name' => $this->ask('Name'),
            'email' => Str::lower((string) $this->ask('Email')),
            'password' => $this->secret('Password', fallback: false),
            'password_confirmation' => $this->secret('Repeat the password', fallback: false),
            'role' => UserRole::FinanceAdmin->value,
            'is_active' => true,
        ];

        // The same rules as the admin form for new users.
        $validator = Validator::make($input, [
            ...(new SaveUserRequest)->rules(),
            'password_confirmation' => ['same:password'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        /** @var array{name: string, email: string, password: string} $valid */
        $valid = $validator->validated();

        $action->execute(null, new UserData(
            name: $valid['name'],
            email: $valid['email'],
            role: UserRole::FinanceAdmin,
            companyId: null,
            vendorId: null,
            isActive: true,
            password: $valid['password'],
        ));

        $this->info("Created the finance admin {$valid['email']}.");

        return self::SUCCESS;
    }
}
