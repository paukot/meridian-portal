<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Console\Command\Command;

/**
 * Lets a visitor of the public demo restore its starting data. The cooldown is shared by all
 * visitors, because a reset also ends the sessions of everyone else.
 */
class DemoResetController extends Controller
{
    private const string COOLDOWN = 'demo-reset';

    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(config()->boolean('meridian.demo_mode') && config()->boolean('meridian.demo_reset_enabled'), 404);

        if (RateLimiter::tooManyAttempts(self::COOLDOWN, 1)) {
            $minutes = (int) ceil(RateLimiter::availableIn(self::COOLDOWN) / 60);

            return back()->with('error', "The demo was reset recently. You can reset it again in {$minutes} min.");
        }

        if (Artisan::call('app:demo-reset') !== Command::SUCCESS) {
            return back()->with('error', 'The demo is being reset right now. Try again in a moment.');
        }

        // Only now, because the reset empties the cache.
        RateLimiter::hit(self::COOLDOWN, config()->integer('meridian.demo_reset_cooldown_minutes') * 60);

        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'The demo is back to its starting data. Pick a role to continue.');
    }
}
