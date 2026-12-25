<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Quotes\RejectQuoteAction;
use App\Http\Requests\Quotes\RejectQuoteRequest;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

class RejectQuoteController extends Controller
{
    public function __invoke(RejectQuoteRequest $request, Quote $quote, #[CurrentUser] User $user, RejectQuoteAction $action): RedirectResponse
    {
        $quote = $action->execute($user, $quote, $request->reason());

        return back(303)->with('success', "Quote {$quote->number} rejected.");
    }
}
