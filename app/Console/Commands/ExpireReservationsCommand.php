<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Inventory\ReleaseExpiredReservationsAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reservations:expire')]
#[Description('Expire unconfirmed orders whose stock hold ran out')]
class ExpireReservationsCommand extends Command
{
    public function handle(ReleaseExpiredReservationsAction $action): int
    {
        $expired = $action->execute();
        $this->info("Expired {$expired->orders} orders and released {$expired->reservations} reservations.");

        return self::SUCCESS;
    }
}
