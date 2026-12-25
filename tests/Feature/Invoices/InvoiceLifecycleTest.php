<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CreditExposureCalculator;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->invoice = Invoice::factory()->issued()->create();
    $this->buyer = User::factory()->for($this->invoice->company)->create();
    $this->manager = User::factory()->vendorManager($this->invoice->vendor)->create();
    $this->admin = User::factory()->financeAdmin()->create();
});

it('records a payment and frees the credit', function (string $state): void {
    $this->invoice->update(['status' => $state]);
    $exposure = fn (): int => app(CreditExposureCalculator::class)->forCompany($this->invoice->company)->exposureCents;
    $before = $exposure();

    $this->actingAs($this->admin)->post("/invoices/{$this->invoice->id}/mark-paid")->assertStatus(303)->assertSessionHas('success');

    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($this->invoice->paid_at?->equalTo(now()))->toBeTrue()
        ->and($before)->toBe($this->invoice->total_cents)
        ->and($exposure())->toBe(0)
        ->and($this->invoice->auditLogs()->sole()->only(['event', 'actor_id']))
        ->toBe(['event' => 'invoice.marked_paid', 'actor_id' => $this->admin->id]);
})->with(['issued', 'overdue']);

it('refuses payment in any other status', function (string $status): void {
    $this->invoice->update(['status' => $status]);

    $this->actingAs($this->manager)->postJson("/invoices/{$this->invoice->id}/mark-paid")->assertConflict();

    expect($this->invoice->refresh()->paid_at)->toBeNull();
})->with(['generating', 'paid', 'void']);

it('voids an invoice with a reason', function (): void {
    $this->actingAs($this->manager)->postJson("/invoices/{$this->invoice->id}/void")->assertJsonValidationErrorFor('void_reason');
    $this->actingAs($this->manager)->post("/invoices/{$this->invoice->id}/void", ['void_reason' => 'Wrong VAT rate'])->assertStatus(303);

    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Void)
        ->and($this->invoice->void_reason)->toBe('Wrong VAT rate')
        ->and($this->invoice->voided_at?->equalTo(now()))->toBeTrue();
});

it('does not let buyers or other tenants change an invoice', function (string $action): void {
    $url = "/invoices/{$this->invoice->id}/{$action}";

    $this->actingAs($this->buyer)->post($url, ['void_reason' => 'x'])->assertForbidden();
    $this->actingAs(User::factory()->create())->post($url, ['void_reason' => 'x'])->assertNotFound();
    $this->actingAs(User::factory()->vendorManager()->create())->post($url, ['void_reason' => 'x'])->assertNotFound();

    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Issued);
})->with(['mark-paid', 'void']);

it('marks only issued invoices past their due date as overdue', function (): void {
    $this->invoice->update(['due_at' => now()->subSecond()]);
    $dueNow = Invoice::factory()->issued()->create(['due_at' => now()]);
    $paid = Invoice::factory()->paid()->create(['due_at' => now()->subDay()]);

    $this->artisan('invoices:mark-overdue')->expectsOutput('Marked 1 invoices as overdue.')->assertSuccessful();

    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Overdue)
        ->and($dueNow->refresh()->status)->toBe(InvoiceStatus::Issued)
        ->and($paid->refresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($this->invoice->auditLogs()->pluck('event')->all())->toBe(['invoice.marked_overdue']);
});

it('downloads the PDF for both parties and finance admins', function (): void {
    Storage::disk('local')->put((string) $this->invoice->pdf_path, '%PDF-test');

    foreach ([$this->buyer, $this->manager, $this->admin] as $user) {
        $response = $this->actingAs($user)->get("/invoices/{$this->invoice->id}/download");

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload("{$this->invoice->invoice_number}.pdf");
        expect($response->streamedContent())->toBe('%PDF-test');
    }
});

it('hides the PDF from other companies and vendors', function (): void {
    Storage::disk('local')->put((string) $this->invoice->pdf_path, '%PDF-test');

    $this->actingAs(User::factory()->create())->get("/invoices/{$this->invoice->id}/download")->assertNotFound();
    $this->actingAs(User::factory()->vendorManager()->create())->get("/invoices/{$this->invoice->id}/download")->assertNotFound();
});

it('answers 409 while there is no file', function (?string $path): void {
    $this->invoice->update(['pdf_path' => $path, 'status' => $path === null ? InvoiceStatus::Generating : InvoiceStatus::Issued]);

    $this->actingAs($this->buyer)->getJson("/invoices/{$this->invoice->id}/download")->assertConflict();
})->with(['still generating' => [null], 'file is gone' => ['invoices/1/missing.pdf']]);

it('refuses to void a paid or already void invoice', function (string $state): void {
    $this->invoice->update(['status' => $state]);
    $before = $this->invoice->refresh()->getAttributes();

    $this->actingAs($this->manager)->postJson("/invoices/{$this->invoice->id}/void", ['void_reason' => 'Too late'])->assertConflict();

    expect($this->invoice->refresh()->getAttributes())->toBe($before)
        ->and($this->invoice->auditLogs()->exists())->toBeFalse();
})->with(['paid', 'void']);
