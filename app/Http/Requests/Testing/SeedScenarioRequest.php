<?php

declare(strict_types=1);

namespace App\Http\Requests\Testing;

use App\Enums\TestingScenario;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SeedScenarioRequest extends FormRequest
{
    /**
     * Rejects overrides a scenario does not know, so a typo in a spec fails at once.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'scenario' => ['required', 'string', Rule::enum(TestingScenario::class)],
            'overrides' => ['nullable', 'array:stockOnHand'],
            'overrides.stockOnHand' => [
                'prohibited_unless:scenario,'.TestingScenario::LowStockRace->value,
                'integer',
                'between:0,1000000',
            ],
        ];
    }

    public function scenario(): TestingScenario
    {
        return TestingScenario::from($this->string('scenario')->value());
    }

    /**
     * @return array{stockOnHand?: int}
     */
    public function overrides(): array
    {
        return $this->has('overrides.stockOnHand') ? ['stockOnHand' => $this->integer('overrides.stockOnHand')] : [];
    }
}
