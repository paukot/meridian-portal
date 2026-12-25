<?php

declare(strict_types=1);

use App\Actions\Admin\UpsertUserAction;
use App\Data\UserData;
use App\Enums\DemoPersona;
use App\Models\User;
use Database\Seeders\BasePortalSeeder;
use Illuminate\Support\Facades\Auth;

beforeEach(function (): void {
    $this->admin = User::factory()->financeAdmin()->create();
    $this->user = User::factory()->create();

    // A real next request reads the account from the database again.
    $this->nextRequest = function (): void {
        Auth::forgetGuards();
    };

    $this->changePassword = function (User $account): void {
        app(UpsertUserAction::class)->execute($this->admin, new UserData(
            name: $account->name,
            email: $account->email,
            role: $account->role,
            companyId: $account->company_id,
            vendorId: $account->vendor_id,
            isActive: true,
            password: 'a-new-password',
        ), $account->fresh());
    };
});

it('ends an existing session after an admin changes the password', function (): void {
    $this->post('/login', ['email' => $this->user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    ($this->nextRequest)();
    $this->get('/dashboard')->assertOk();

    ($this->changePassword)($this->user);
    ($this->nextRequest)();

    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

it('signs in again from the remember-me cookie until the password changes', function (bool $passwordChanged): void {
    $response = $this->post('/login', ['email' => $this->user->email, 'password' => 'password', 'remember' => true]);
    $name = Auth::guard('web')->getRecallerName();
    $recaller = $response->getCookie($name)->getValue();

    if ($passwordChanged) {
        ($this->changePassword)($this->user);
    }

    // The session has expired; only the cookie is left.
    $this->app['session']->flush();
    ($this->nextRequest)();
    $again = $this->withCookie($name, $recaller)->get('/dashboard');

    $passwordChanged ? $again->assertRedirect('/login') : $again->assertOk();
})->with(['same password' => [false], 'changed password' => [true]]);

it('keeps an admin signed in who changes their own password', function (): void {
    $this->post('/login', ['email' => $this->admin->email, 'password' => 'password']);
    ($this->nextRequest)();

    $this->put("/admin/users/{$this->admin->id}", [
        'name' => $this->admin->name,
        'email' => $this->admin->email,
        'role' => 'finance_admin',
        'is_active' => true,
        'password' => 'a-new-password',
    ])->assertSessionHasNoErrors();
    ($this->nextRequest)();

    $this->get('/dashboard')->assertOk();
});

it('keeps a demo visitor signed in, also after a demo reset', function (): void {
    config(['meridian.demo_mode' => true, 'meridian.demo_reset_enabled' => true]);
    $this->seed(BasePortalSeeder::class);
    $login = ['persona' => DemoPersona::BuyerA->value];

    $this->post('/demo-login', $login)->assertRedirect('/dashboard');
    ($this->nextRequest)();
    $this->get('/dashboard')->assertOk();

    $this->post('/demo-reset')->assertRedirect('/login');
    ($this->nextRequest)();
    $this->assertGuest();

    $this->post('/demo-login', $login)->assertRedirect('/dashboard');
    ($this->nextRequest)();
    $this->get('/dashboard')->assertOk();
});

it('logs out of a signed-in session', function (): void {
    $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);
    ($this->nextRequest)();
    $this->get('/dashboard')->assertOk();

    $this->post('/logout')->assertRedirect('/login');
    ($this->nextRequest)();

    $this->get('/dashboard')->assertRedirect('/login');
});
