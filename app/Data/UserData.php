<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\UserRole;
use SensitiveParameter;

readonly class UserData
{
    /**
     * @param  string|null  $password  Null keeps the current password.
     */
    public function __construct(
        public string $name,
        public string $email,
        public UserRole $role,
        public ?int $companyId,
        public ?int $vendorId,
        public bool $isActive,
        #[SensitiveParameter]
        public ?string $password,
    ) {}
}
