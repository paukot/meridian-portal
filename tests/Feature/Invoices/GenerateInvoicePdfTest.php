<?php

declare(strict_types=1);

use App\Actions\Invoices\IssueInvoiceForOrderAction;
use App\Actions\Invoices\VoidInvoiceAction;
use App\Contracts\InvoicePdfRenderer;
use App\Enums\InvoiceStatus;
use App\Jobs\GenerateInvoicePdfJob;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\Vendor;
use App\Services\DompdfInvoiceRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->order = Order::factory()->for(Vendor::factory()->state(['default_payment_terms_days' => 14]))->confirmed()->create();
    OrderItem::factory()->for($this->order)->create();
    $this->invoice = Invoice::factory()->create(['order_id' => $this->order->id]);
});

it('stores the PDF privately and issues the invoice', function (): void {
    GenerateInvoicePdfJob::dispatch($this->invoice);

    $this->invoice->refresh();
    $path = "invoices/{$this->invoice->vendor_id}/{$this->invoice->invoice_number}.pdf";
    expect($this->invoice->status)->toBe(InvoiceStatus::Issued)
        ->and($this->invoice->pdf_path)->toBe($path)
        ->and($this->invoice->issued_at?->equalTo(now()))->toBeTrue()
        ->and($this->invoice->due_at?->equalTo(now()->addDays(14)))->toBeTrue()
        ->and(Storage::disk('local')->get($path))->toStartWith('%PDF-')
        ->and($this->invoice->auditLogs()->sole()->only(['event', 'actor_id']))->toBe(['event' => 'invoice.issued', 'actor_id' => null]);
});

it('prints the parties, both dates, the lines and the totals', function (): void {
    $this->invoice->update(['subtotal_cents' => 123_450, 'tax_rate_bps' => 850, 'tax_cents' => 10_493, 'total_cents' => 133_943]);
    $item = $this->order->items()->sole();
    $this->invoice->vendor->update(['name' => 'Łódź <Pumps>']);
    $this->invoice->refresh()->forceFill(['issued_at' => '2026-03-01', 'due_at' => '2026-03-15']);

    $this->view('pdf.invoice', ['invoice' => $this->invoice, 'items' => [$item], 'isFirst' => true, 'isLast' => true])
        ->assertSee([$this->invoice->invoice_number, 'Łódź <Pumps>', $this->invoice->vendor->tax_id, $this->invoice->company->tax_id])
        ->assertSee([$item->sku_snapshot, '1 Mar 2026', '15 Mar 2026', $this->order->number])
        ->assertSee(['$1,234.50', 'VAT 8.5%', '$104.93', '$1,339.43']);
});

it('splits a long invoice into parts without losing its pages', function (): void {
    $item = $this->order->items()->sole();
    $lines = array_map(fn (int $id): OrderItem => $item->replicate()->forceFill(['id' => $id]), range(1, 201));
    $this->invoice->load('order')->order->setRelation('items', $item->newCollection($lines));

    $pdf = (new DompdfInvoiceRenderer)->render($this->invoice);

    // 100 lines need 4 pages, and the third part has only 1 line.
    expect(preg_match_all('~/Type /Page\b~', $pdf))->toBe(9);
});

it('throws the file away when the invoice was voided during rendering', function (): void {
    $manager = User::factory()->vendorManager($this->invoice->vendor)->create();
    $this->app->instance(InvoicePdfRenderer::class, new class($manager) implements InvoicePdfRenderer
    {
        public function __construct(private readonly User $manager) {}

        public function render(Invoice $invoice): string
        {
            app(VoidInvoiceAction::class)->execute($this->manager, Invoice::query()->findOrFail($invoice->id), 'Wrong price');

            return '%PDF-';
        }
    });

    GenerateInvoicePdfJob::dispatch($this->invoice);

    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Void)
        ->and($this->invoice->pdf_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('fails and stays in generating when the file cannot be written', function (): void {
    Storage::shouldReceive('disk->put')->once()->andReturnFalse();

    expect(fn () => GenerateInvoicePdfJob::dispatchSync($this->invoice))->toThrow(RuntimeException::class, 'Could not store the PDF')
        ->and($this->invoice->refresh()->status)->toBe(InvoiceStatus::Generating)
        ->and($this->invoice->pdf_path)->toBeNull();
});

it('keeps the issued file and dates when the job runs twice', function (): void {
    GenerateInvoicePdfJob::dispatch($this->invoice);
    $issued = $this->invoice->refresh()->getAttributes();
    $this->travel(1)->day();

    GenerateInvoicePdfJob::dispatch($this->invoice);

    expect($this->invoice->refresh()->getAttributes())->toBe($issued)
        ->and(Storage::disk('local')->exists((string) $this->invoice->pdf_path))->toBeTrue()
        ->and($this->invoice->auditLogs()->count())->toBe(1);
});

it('starts no job when the order transaction rolls back', function (): void {
    $order = Order::factory()->confirmed()->create();

    expect(fn () => DB::transaction(function () use ($order): never {
        app(IssueInvoiceForOrderAction::class)->createPending($order->placedBy, $order);

        throw new RuntimeException('Rolled back');
    }))->toThrow(RuntimeException::class, 'Rolled back');

    expect($order->invoice()->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('starts the job again for invoices stuck without a PDF', function (): void {
    Queue::fake([GenerateInvoicePdfJob::class]);
    $this->travel(15)->minutes();
    $this->travel(1)->second();
    Invoice::factory()->create();
    Invoice::factory()->issued()->create(['created_at' => now()->subDay()]);
    Invoice::factory()->void()->create(['created_at' => now()->subDay()]);

    $this->artisan('invoices:retry-generation')->expectsOutput('Retried 1 stuck invoices.')->assertSuccessful();

    Queue::assertPushed(GenerateInvoicePdfJob::class, 1);
    Queue::assertPushed(fn (GenerateInvoicePdfJob $job): bool => $job->invoice->is($this->invoice));
});
