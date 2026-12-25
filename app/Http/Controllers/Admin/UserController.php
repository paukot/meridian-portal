<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\UpsertUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUserRequest;
use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(#[CurrentUser] User $actor): Response
    {
        Gate::authorize('viewAny', User::class);

        return Inertia::render('Admin/Users/Index', [
            'users' => User::query()
                ->with(['company', 'vendor'])
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(25)
                ->through(fn (User $account): array => [
                    ...$account->only(['id', 'name', 'email', 'role', 'is_active']),
                    'organisation' => $account->company->name ?? $account->vendor?->name,
                    'can_update' => $actor->can('update', $account),
                ]),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('Admin/Users/Form', ['account' => null, ...$this->tenantOptions()]);
    }

    public function store(SaveUserRequest $request, #[CurrentUser] User $actor, UpsertUserAction $action): RedirectResponse
    {
        $account = $action->execute($actor, $request->toData());

        return redirect()->route('admin.users.index')->with('success', "Account for {$account->name} created.");
    }

    public function edit(User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render('Admin/Users/Form', [
            'account' => $user->only(['id', 'name', 'email', 'role', 'company_id', 'vendor_id', 'is_active']),
            ...$this->tenantOptions(),
        ]);
    }

    public function update(SaveUserRequest $request, User $user, #[CurrentUser] User $actor, UpsertUserAction $action): RedirectResponse
    {
        $account = $action->execute($actor, $request->toData(), $user);

        return redirect()->route('admin.users.index')->with('success', "Account for {$account->name} saved.");
    }

    /**
     * @return array<string, mixed>
     */
    private function tenantOptions(): array
    {
        return [
            'companies' => Company::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'vendors' => Vendor::query()->orderBy('name')->get(['id', 'name', 'is_active']),
        ];
    }
}
