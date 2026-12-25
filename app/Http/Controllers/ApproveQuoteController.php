<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Quotes\ApproveQuoteAction;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ApproveQuoteController extends Controller
{
    public function __invoke(Quote $quote, #[CurrentUser] User $user, ApproveQuoteAction $action): RedirectResponse
    {
        Gate::authorize('approve', $quote);

        $quote = $action->execute($user, $quote);

        return back(303)->with('success', "Quote {$quote->number} approved.");
    }
}
