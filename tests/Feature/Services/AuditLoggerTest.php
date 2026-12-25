<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Quote;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

it('records who changed what', function (): void {
    $quote = Quote::factory()->submitted()->create();
    $manager = User::factory()->vendorManager($quote->vendor)->create();

    $log = app(AuditLogger::class)->record(
        'quote.rejected',
        $quote,
        $manager,
        ['status' => 'submitted'],
        ['status' => 'rejected'],
        ['reason' => 'Out of season'],
    )->refresh();

    expect($log->auditable_type)->toBe('quote')
        ->and($log->auditable?->is($quote))->toBeTrue()
        ->and($log->actor?->is($manager))->toBeTrue()
        ->and($log->event)->toBe('quote.rejected')
        ->and($log->old_values)->toBe(['status' => 'submitted'])
        ->and($log->new_values)->toBe(['status' => 'rejected'])
        ->and($log->metadata)->toBe(['reason' => 'Out of season'])
        ->and($log->created_at)->not->toBeNull();
});

it('records system work without an actor', function (): void {
    $log = app(AuditLogger::class)->record('quote.expired', Quote::factory()->expired()->create());

    expect($log->refresh()->actor_id)->toBeNull();
});

it('is rolled back together with the change it describes', function (): void {
    $quote = Quote::factory()->create();

    expect(fn () => DB::transaction(function () use ($quote): never {
        app(AuditLogger::class)->record('quote.submitted', $quote);

        throw new RuntimeException('The change failed.');
    }))->toThrow(RuntimeException::class);

    expect(AuditLog::query()->count())->toBe(0);
});

it('cannot be updated or deleted', function (): void {
    $log = AuditLog::factory()->create();

    expect(fn () => $log->update(['event' => 'quote.approved']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and(AuditLog::query()->sole()->event)->toBe('quote.created');
});
