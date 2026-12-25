<?php

declare(strict_types=1);

use App\Enums\BulkImportStatus;
use App\Enums\DemoPersona;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Models\AuditLog;
use App\Models\BulkImport;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Quote;
use App\Models\User;
use App\Services\CreditExposureCalculator;
use App\Services\PortalResetter;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

it('replaces everything with a demo dataset that fills every screen', function (): void {
    config(['meridian.demo_mode' => true]);
    User::factory()->financeAdmin()->create(['email' => 'visitor@example.test']);

    $this->artisan('app:demo-reset')->assertSuccessful();

    expect(User::query()->count())->toBe(4)
        ->and(Quote::query()->toBase()->distinct()->pluck('status')->all())->toEqualCanonicalizing([
            QuoteStatus::Draft->value, QuoteStatus::Submitted->value, QuoteStatus::Approved->value, QuoteStatus::Rejected->value, QuoteStatus::Converted->value,
        ])
        ->and(Order::query()->toBase()->distinct()->pluck('status')->all())->toEqualCanonicalizing([
            OrderStatus::PendingConfirmation->value, OrderStatus::PartiallyFulfilled->value, OrderStatus::Fulfilled->value, OrderStatus::Cancelled->value,
        ])
        ->and(Invoice::query()->toBase()->distinct()->pluck('status')->all())->toEqualCanonicalizing([
            InvoiceStatus::Issued->value, InvoiceStatus::Overdue->value, InvoiceStatus::Paid->value, InvoiceStatus::Void->value,
        ])
        ->and(BulkImport::query()->sole())
        ->status->toBe(BulkImportStatus::CompletedWithWarnings)
        ->valid_rows->toBe(3)
        ->failed_rows->toBe(3);
});

it('keeps the demo dates in the past and in order', function (): void {
    $this->artisan('app:demo-reset --force')->assertSuccessful();
    $overdue = Invoice::query()->where('status', InvoiceStatus::Overdue)->sole();

    expect($overdue->due_at->isPast())->toBeTrue()
        ->and($overdue->issued_at->diffInDays(now()))->toBeGreaterThan(40)
        ->and(AuditLog::query()->where('created_at', '>', now())->exists())->toBeFalse()
        ->and(Carbon::hasTestNow())->toBeFalse();
});

it('renders a PDF for every demo invoice', function (): void {
    $this->artisan('app:demo-reset --force')->assertSuccessful();
    $this->actingAs(User::query()->where('email', DemoPersona::FinanceAdmin->email())->sole());

    foreach (Invoice::query()->get() as $invoice) {
        expect(Storage::disk('local')->get($invoice->pdf_path))->toStartWith('%PDF-');
        $this->get("/invoices/{$invoice->id}/download")->assertOk()->assertDownload("{$invoice->invoice_number}.pdf");
    }
});

it('leaves visitors room to trade', function (): void {
    $this->artisan('app:demo-reset --force')->assertSuccessful();
    $buyer = User::query()->where('email', DemoPersona::BuyerA->email())->sole();
    $pending = Order::query()->where('status', OrderStatus::PendingConfirmation)->sole();

    expect(app(CreditExposureCalculator::class)->forCompany($buyer->company)->availableCents)->toBeGreaterThan(1_000_000)
        ->and($pending->stockReservations()->min('expires_at'))->toBeGreaterThan(now()->addDay()->toDateTimeString());
});

it('gives the same dataset every night', function (): void {
    $snapshot = fn (): array => [Order::query()->orderBy('id')->pluck('total_cents', 'number')->all(), Invoice::query()->orderBy('id')->pluck('id')->all()];

    $this->artisan('app:demo-reset --force')->assertSuccessful();
    $first = $snapshot();
    $this->artisan('app:demo-reset --force')->assertSuccessful();

    expect($snapshot())->toBe($first);
});

it('refuses to reset when demo mode is off or a reset is running', function (): void {
    $user = User::factory()->financeAdmin()->create();
    $this->artisan('app:demo-reset')->assertFailed();

    Cache::lock(PortalResetter::LOCK, 60)->get();
    $this->artisan('app:demo-reset --force')->assertFailed();

    expect($user->fresh())->not->toBeNull();
});

it('schedules the reset only for the demo', function (bool $demoMode, bool $resetEnabled, bool $runs): void {
    config(['meridian.demo_mode' => $demoMode, 'meridian.demo_reset_enabled' => $resetEnabled]);
    $event = collect(app(Schedule::class)->events())
        ->sole(fn (Event $event): bool => str_contains((string) $event->command, 'app:demo-reset'));

    expect($event->expression)->toBe('30 3 * * *')
        ->and($event->filtersPass($this->app))->toBe($runs);
})->with([
    [true, true, true],
    [true, false, false],
    [false, true, false],
]);

it('seeds an empty demo database once', function (): void {
    config(['meridian.demo_mode' => true]);

    $this->artisan('app:bootstrap')->assertSuccessful();
    $orders = Order::query()->count();
    $this->artisan('app:bootstrap')->assertSuccessful();

    expect($orders)->toBeGreaterThan(0)
        ->and(Order::query()->count())->toBe($orders);
});

it('seeds only the base data for E2E tests', function (): void {
    $this->artisan('app:bootstrap')->assertSuccessful();

    expect(User::query()->count())->toBe(4)
        ->and(Order::query()->count())->toBe(0);
});

it('never seeds accounts into a real production database', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    $this->artisan('app:bootstrap')->assertSuccessful();

    expect(User::query()->count())->toBe(0);
});
