<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates a buyer unless a role state is applied.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password = null;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::Buyer,
            'company_id' => Company::factory(),
            'vendor_id' => null,
            'is_active' => true,
        ];
    }

    public function vendorManager(?Vendor $vendor = null): static
    {
        return $this->state([
            'role' => UserRole::VendorManager,
            'company_id' => null,
            'vendor_id' => $vendor ?? Vendor::factory(),
        ]);
    }

    public function financeAdmin(): static
    {
        return $this->state([
            'role' => UserRole::FinanceAdmin,
            'company_id' => null,
            'vendor_id' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
