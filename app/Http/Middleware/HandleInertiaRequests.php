<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\DemoPersona;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Props shared with every page. Mirrored by `SharedProps` in resources/js/types/inertia.ts.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => fn (): array => ['user' => $this->user($request->user())],
            'flash' => fn (): array => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'shortages' => $request->session()->get('error_details.shortages', []),
            ],
            'notifications' => fn (): array => ['unreadCount' => $request->user()?->unreadNotifications()->count() ?? 0],
            // Only loaded when the bell opens.
            'latestNotifications' => Inertia::optional(fn (): array => $this->latestNotifications($request->user())),
            'demo' => fn (): array => $this->demo(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function user(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $user->loadMissing(['company', 'vendor']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'company' => $user->company?->only(['id', 'name', 'currency']),
            'vendor' => $user->vendor?->only(['id', 'name', 'currency']),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function latestNotifications(?User $user): array
    {
        $notifications = $user?->notifications()->limit(5)->get()->map(User::presentNotification(...))->all();

        return array_values($notifications ?? []);
    }

    /**
     * @return array{enabled: bool, resetEnabled: bool, resetAtUtc: string|null, personas: list<array<string, string>>}
     */
    private function demo(): array
    {
        $isEnabled = config()->boolean('meridian.demo_mode');
        $isResetEnabled = $isEnabled && config()->boolean('meridian.demo_reset_enabled');

        return [
            'enabled' => $isEnabled,
            'resetEnabled' => $isResetEnabled,
            'resetAtUtc' => $isResetEnabled ? config()->string('meridian.demo_reset_at') : null,
            'personas' => $isEnabled ? array_map(fn (DemoPersona $persona): array => [
                'slug' => $persona->value,
                'label' => $persona->label(),
                'role' => $persona->role()->value,
                'email' => $persona->email(),
                'summary' => $persona->summary(),
            ], DemoPersona::cases()) : [],
        ];
    }
}
