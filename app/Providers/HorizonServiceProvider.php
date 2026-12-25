<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Horizon opens the dashboard to everyone in the local environment by default. Always apply
     * the gate instead, so local behaviour matches production.
     */
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(fn (Request $request): bool => Gate::forUser($request->user())->check('viewHorizon'));
    }

    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (User $user): bool => $user->role === UserRole::FinanceAdmin);
    }
}
