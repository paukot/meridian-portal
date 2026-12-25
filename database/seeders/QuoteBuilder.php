<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Quotes\ApproveQuoteAction;
use App\Actions\Quotes\CreateDraftQuoteAction;
use App\Actions\Quotes\SubmitQuoteAction;
use App\Data\RequestedLinesData;
use App\Models\Company;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;

/**
 * Takes seeded quotes through the real actions, so they get prices, audit entries and notifications.
 */
class QuoteBuilder
{
    public function __construct(
        private readonly CreateDraftQuoteAction $createDraft,
        private readonly SubmitQuoteAction $submit,
        private readonly ApproveQuoteAction $approve,
    ) {}

    /**
     * @param  array<int, int>  $quantities  Keyed by product ID.
     */
    public function draft(User $buyer, User $manager, array $quantities, ?string $notes = null): Quote
    {
        return $this->createDraft->execute(
            $buyer,
            Company::query()->findOrFail($buyer->company_id),
            Vendor::query()->findOrFail($manager->vendor_id),
            new RequestedLinesData($quantities, $notes),
        );
    }

    /**
     * @param  array<int, int>  $quantities  Keyed by product ID.
     */
    public function submitted(User $buyer, User $manager, array $quantities, ?string $notes = null): Quote
    {
        return $this->submit->execute($buyer, $this->draft($buyer, $manager, $quantities, $notes));
    }

    /**
     * @param  array<int, int>  $quantities  Keyed by product ID.
     */
    public function approved(User $buyer, User $manager, array $quantities, ?string $notes = null): Quote
    {
        return $this->approve->execute($manager, $this->submitted($buyer, $manager, $quantities, $notes));
    }
}
