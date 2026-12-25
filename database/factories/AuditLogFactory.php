<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => User::factory(),
            'auditable_type' => 'quote',
            'auditable_id' => Quote::factory(),
            'event' => 'quote.created',
            'old_values' => null,
            'new_values' => ['status' => 'draft'],
            'metadata' => null,
        ];
    }

    public function bySystem(): static
    {
        return $this->state([
            'actor_id' => null,
        ]);
    }
}
