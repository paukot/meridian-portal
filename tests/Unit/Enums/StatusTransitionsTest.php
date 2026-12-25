<?php

declare(strict_types=1);

use App\Enums\BulkImportStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\InvalidStateTransitionException;

/*
 * The allowed pairs are written out here on purpose. Reading them from the enums would only
 * compare the rules with themselves.
 */
$allowed = [
    QuoteStatus::class => [
        'draft' => ['submitted'],
        'submitted' => ['approved', 'rejected'],
        'approved' => ['converted', 'expired'],
    ],
    OrderStatus::class => [
        'pending_confirmation' => ['confirmed', 'cancelled', 'expired'],
        'confirmed' => ['partially_fulfilled', 'fulfilled', 'cancelled'],
        'partially_fulfilled' => ['fulfilled'],
    ],
    ReservationStatus::class => [
        'active' => ['committed', 'released', 'expired'],
        'committed' => ['consumed', 'released'],
    ],
    InvoiceStatus::class => [
        'generating' => ['issued', 'void'],
        'issued' => ['paid', 'overdue', 'void'],
        'overdue' => ['paid', 'void'],
    ],
    BulkImportStatus::class => [
        'pending' => ['processing', 'failed'],
        'processing' => ['completed', 'completed_with_warnings', 'failed'],
    ],
];

$pairs = function (bool $isAllowed) use ($allowed): array {
    $matching = [];

    foreach ($allowed as $enum => $transitions) {
        foreach ($enum::cases() as $from) {
            foreach ($enum::cases() as $to) {
                if (in_array($to->value, $transitions[$from->value] ?? [], true) === $isAllowed) {
                    $matching[class_basename($enum).": {$from->value} to {$to->value}"] = [$from, $to];
                }
            }
        }
    }

    return $matching;
};

it('allows the transition', function (BackedEnum $from, BackedEnum $to): void {
    expect($from->canTransitionTo($to))->toBeTrue()
        ->and(fn () => $from->assertTransitionTo($to))->not->toThrow(InvalidStateTransitionException::class);
})->with($pairs(true));

it('refuses the transition', function (BackedEnum $from, BackedEnum $to): void {
    expect($from->canTransitionTo($to))->toBeFalse()
        ->and(fn () => $from->assertTransitionTo($to))->toThrow(InvalidStateTransitionException::class);
})->with($pairs(false));

it('names the record and both statuses in the message', function (): void {
    QuoteStatus::Rejected->assertTransitionTo(QuoteStatus::Converted);
})->throws(InvalidStateTransitionException::class, 'Cannot transition quote from "rejected" to "converted".');
