<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Data\UserData;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SaveUserRequest extends FormRequest
{
    public function authorize(): Response
    {
        $account = $this->account();

        return $account === null
            ? Gate::inspect('create', User::class)
            : Gate::inspect('update', $account);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($this->account())],
            'role' => ['required', Rule::enum(UserRole::class)],
            'company_id' => ['exclude_unless:role,'.UserRole::Buyer->value, 'required', 'integer', 'exists:companies,id'],
            'vendor_id' => ['exclude_unless:role,'.UserRole::VendorManager->value, 'required', 'integer', 'exists:vendors,id'],
            'is_active' => ['required', 'boolean'],
            'password' => [$this->account() === null ? 'required' : 'nullable', 'string', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['company_id' => 'company', 'vendor_id' => 'vendor'];
    }

    public function toData(): UserData
    {
        return new UserData(
            name: $this->string('name')->toString(),
            email: $this->string('email')->toString(),
            role: UserRole::from($this->string('role')->toString()),
            companyId: $this->filled('company_id') ? $this->integer('company_id') : null,
            vendorId: $this->filled('vendor_id') ? $this->integer('vendor_id') : null,
            isActive: $this->boolean('is_active'),
            password: $this->filled('password') ? $this->string('password')->toString() : null,
        );
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    private function account(): ?User
    {
        $account = $this->route('user');

        return $account instanceof User ? $account : null;
    }
}
