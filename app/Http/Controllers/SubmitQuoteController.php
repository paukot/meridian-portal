<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Quotes\SubmitQuoteAction;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class SubmitQuoteController extends Controller
{
    public function __invoke(Quote $quote, #[CurrentUser] User $user, SubmitQuoteAction $action): RedirectResponse
    {
        Gate::authorize('submit', $quote);

        $quote = $action->execute($user, $quote);
        $message = $quote->auto_approved
            ? "Quote {$quote->number} was approved automatically because it fits your credit limit."
            : "Quote {$quote->number} sent to the vendor for review.";

        return back(303)->with('success', $message);
    }
}
