<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Company;
use App\Models\IdempotencyKey;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IdempotencyKey>
 */
class IdempotencyKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'key' => fake()->unique()->uuid(),
            'request_hash' => hash('sha256', fake()->uuid()),
            'response_status' => 201,
            'response_body' => ['id' => 1],
            'expires_at' => now()->addDay(),
        ];
    }

    public function expired(): static
    {
        return $this->state([
            'expires_at' => now()->subMinute(),
        ]);
    }
}
