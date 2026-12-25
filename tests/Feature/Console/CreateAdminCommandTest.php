<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

it('creates an active finance admin without printing the password', function (): void {
    $this->artisan('app:create-admin')
        ->expectsQuestion('Name', 'Nora Berg')
        ->expectsQuestion('Email', 'Nora@Example.test')
        ->expectsQuestion('Password', 'a-long-secret')
        ->expectsQuestion('Repeat the password', 'a-long-secret')
        ->doesntExpectOutputToContain('a-long-secret')
        ->assertSuccessful();

    $admin = User::query()->sole();

    expect($admin)
        ->email->toBe('nora@example.test')
        ->role->toBe(UserRole::FinanceAdmin)
        ->is_active->toBeTrue()
        ->and(Hash::check('a-long-secret', $admin->password))->toBeTrue()
        ->and(AuditLog::query()->sole())
        ->event->toBe('user.created')
        ->actor_id->toBeNull()
        ->new_values->password->toBe('[hidden]');
});

it('creates nothing from invalid answers', function (string $email, string $password, string $repeated): void {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->artisan('app:create-admin')
        ->expectsQuestion('Name', 'Nora Berg')
        ->expectsQuestion('Email', $email)
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Repeat the password', $repeated)
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
})->with([
    'taken email' => ['taken@example.test', 'a-long-secret', 'a-long-secret'],
    'short password' => ['nora@example.test', 'short', 'short'],
    'mistyped password' => ['nora@example.test', 'a-long-secret', 'a-long-secrte'],
]);

it('does not take the password as an argument', function (): void {
    $definition = Artisan::all()['app:create-admin']->getDefinition();

    expect($definition->getArguments())->not->toHaveKey('password')
        ->and($definition->hasOption('password'))->toBeFalse();
});
