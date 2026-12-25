<?php

declare(strict_types=1);

use App\Enums\DemoPersona;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->admin = User::factory()->financeAdmin()->create();
    $this->company = Company::factory()->create();
    $this->vendor = Vendor::factory()->create();
    $this->input = [
        'name' => 'Nora Berg',
        'email' => 'Nora@Example.test',
        'role' => 'buyer',
        'company_id' => $this->company->id,
        'vendor_id' => $this->vendor->id,
        'is_active' => true,
        'password' => 'first-password',
    ];
    $this->actingAs($this->admin);
});

it('stores only the tenant that belongs to the role', function (string $role, bool $hasCompany, bool $hasVendor): void {
    $this->post('/admin/users', [...$this->input, 'role' => $role])->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'nora@example.test')->sole();

    expect($user->role)->toBe(UserRole::from($role))
        ->and($user->company_id)->toBe($hasCompany ? $this->company->id : null)
        ->and($user->vendor_id)->toBe($hasVendor ? $this->vendor->id : null)
        ->and(Hash::check('first-password', $user->password))->toBeTrue();
})->with([['buyer', true, false], ['vendor_manager', false, true], ['finance_admin', false, false]]);

it('never writes a password to the audit log', function (): void {
    $this->post('/admin/users', $this->input);
    $user = User::query()->where('email', 'nora@example.test')->sole();
    $this->put("/admin/users/{$user->id}", [...$this->input, 'password' => 'second-password'])->assertSessionHasNoErrors();

    $logs = AuditLog::query()->orderBy('id')->get();

    expect($logs->pluck('event')->all())->toBe(['user.created', 'user.updated'])
        ->and($logs[0]->new_values['password'])->toBe('[hidden]')
        ->and($logs[1]->old_values)->toBe(['password' => '[hidden]'])
        ->and($logs[1]->new_values)->toBe(['password' => '[hidden]'])
        ->and(Hash::check('second-password', $user->refresh()->password))->toBeTrue();
});

it('keeps the password when none is given', function (): void {
    $user = User::factory()->for($this->company)->create();

    $this->put("/admin/users/{$user->id}", [...$this->input, 'password' => null])->assertSessionHasNoErrors();

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue()
        ->and($user->name)->toBe('Nora Berg');
});

it('moves a user to another role', function (): void {
    $user = User::factory()->for($this->company)->create();

    $this->put("/admin/users/{$user->id}", [...$this->input, 'role' => 'vendor_manager'])->assertSessionHasNoErrors();

    expect($user->refresh()->only(['company_id', 'vendor_id']))->toBe(['company_id' => null, 'vendor_id' => $this->vendor->id]);
});

it('rejects invalid accounts', function (array $input, string $field): void {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->post('/admin/users', [...$this->input, ...$input])->assertSessionHasErrors($field);
})->with([
    'buyer without company' => [['company_id' => null], 'company_id'],
    'vendor manager without vendor' => [['role' => 'vendor_manager', 'vendor_id' => null], 'vendor_id'],
    'unknown role' => [['role' => 'owner'], 'role'],
    'email in use, in other case' => [['email' => 'Taken@example.test'], 'email'],
    'short password' => [['password' => 'short'], 'password'],
    'no password' => [['password' => null], 'password'],
]);

it('stops admins from locking themselves out', function (array $change, string $field): void {
    $this->put("/admin/users/{$this->admin->id}", [
        ...$this->input, 'email' => $this->admin->email, 'role' => 'finance_admin', 'password' => null, ...$change,
    ])->assertSessionHasErrors($field);

    expect($this->admin->refresh()->only(['role', 'is_active']))->toBe(['role' => UserRole::FinanceAdmin, 'is_active' => true]);
})->with([[['is_active' => false], 'is_active'], [['role' => 'buyer'], 'role']]);

it('keeps demo accounts as seeded while demo mode is on', function (): void {
    config(['meridian.demo_mode' => true]);
    $persona = User::factory()->for($this->company)->create(['email' => DemoPersona::BuyerA->email()]);
    $other = User::factory()->for($this->company)->create();

    $this->get("/admin/users/{$persona->id}/edit")->assertForbidden();
    $this->put("/admin/users/{$persona->id}", $this->input)->assertForbidden();
    expect($persona->refresh()->email)->toBe(DemoPersona::BuyerA->email());

    $this->get('/admin/users')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('users.data', fn (Collection $users): bool => $users->firstWhere('id', $persona->id)['can_update'] === false
            && $users->firstWhere('id', $other->id)['can_update'] === true));
    $this->put("/admin/users/{$other->id}", $this->input)->assertSessionHasNoErrors()->assertRedirect('/admin/users');
});

it('treats the same accounts as ordinary users outside demo mode', function (): void {
    $persona = User::factory()->for($this->company)->create(['email' => DemoPersona::BuyerA->email()]);

    $this->put("/admin/users/{$persona->id}", $this->input)->assertSessionHasNoErrors();

    expect($persona->refresh()->email)->toBe('nora@example.test');
});
