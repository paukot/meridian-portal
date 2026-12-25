<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(#[CurrentUser] User $user): Response
    {
        return Inertia::render('Notifications/Index', [
            'entries' => $user->notifications()->paginate(25)->through(User::presentNotification(...)),
        ]);
    }

    public function read(string $notification, #[CurrentUser] User $user): RedirectResponse
    {
        $user->notifications()->findOrFail($notification)->markAsRead();

        return back(303);
    }

    public function readAll(#[CurrentUser] User $user): RedirectResponse
    {
        $user->unreadNotifications()->update(['read_at' => now()]);

        return back(303);
    }
}
