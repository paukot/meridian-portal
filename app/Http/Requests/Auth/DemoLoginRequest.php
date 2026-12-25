<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Enums\DemoPersona;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DemoLoginRequest extends FormRequest
{
    /**
     * Runs before validation, so the endpoint looks absent while demo mode is off.
     */
    public function authorize(): bool
    {
        abort_unless(config()->boolean('meridian.demo_mode'), 404);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'persona' => ['required', 'string', Rule::enum(DemoPersona::class)],
        ];
    }

    public function persona(): DemoPersona
    {
        return DemoPersona::from($this->string('persona')->value());
    }
}
