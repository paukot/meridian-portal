<?php

declare(strict_types=1);

use App\Data\CsvChunk;
use App\Enums\BulkImportRowStatus;
use App\Enums\BulkImportStatus;
use App\Enums\QuoteStatus;
use App\Jobs\FinalizeBulkImportJob;
use App\Jobs\ProcessBulkImportChunkJob;
use App\Models\BulkImport;
use App\Models\BulkImportRow;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Bus\PendingBatch;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->company = Company::factory()->create();
    $this->vendor = Vendor::factory()->create();
    $this->buyer = User::factory()->for($this->company)->create();
    [$this->valve, $this->pump] = array_map(
        fn (string $sku): Product => Product::factory()->for($this->vendor)->create(['sku' => $sku, 'base_price_cents' => 1_000]),
        ['VALVE-200', 'PUMP-110'],
    );
    $this->upload = fn (string $content, array $data = []) => $this->actingAs($this->buyer)->post('/bulk-imports', [
        'vendor_id' => $this->vendor->id,
        'file' => UploadedFile::fake()->createWithContent('restock.csv', $content),
        ...$data,
    ], ['Accept' => 'application/json']);
    $this->errors = fn (): array => BulkImportRow::query()->orderBy('row_number')->pluck('error_message', 'row_number')->all();
});

it('checks every row and finishes with the right totals', function (): void {
    Product::factory()->for($this->vendor)->inactive()->create(['sku' => 'OLD-1']);
    Product::factory()->create(['sku' => 'ELSEWHERE-1']);

    ($this->upload)("sku;quantity;notes\nvalve-200;25;Urgent\nPUMP-110;100000;\nVALVE-200;1;\nOLD-1;1;\nELSEWHERE-1;1;\n;1;\n")
        ->assertRedirect('/bulk-imports/'.BulkImport::query()->sole()->id);

    $import = BulkImport::query()->sole();
    expect($import->only(['status', 'delimiter', 'total_rows', 'valid_rows', 'failed_rows', 'company_id', 'uploaded_by', 'original_filename']))->toBe([
        'status' => BulkImportStatus::CompletedWithWarnings, 'delimiter' => ';', 'total_rows' => 6, 'valid_rows' => 2, 'failed_rows' => 4,
        'company_id' => $this->company->id, 'uploaded_by' => $this->buyer->id, 'original_filename' => 'restock.csv',
    ])
        ->and($import->batch_id)->not->toBeNull()
        ->and($import->file_path)->toStartWith("bulk-imports/{$this->company->id}/")
        ->and(Storage::disk('local')->exists($import->file_path))->toBeTrue()
        ->and(($this->errors)())->toBe([
            2 => null,
            3 => null,
            4 => 'Duplicate SKU in upload (first seen on row 2)',
            5 => 'Product is no longer available',
            6 => 'Unknown SKU for this vendor',
            7 => 'SKU is missing',
        ])
        ->and($import->rows()->where('row_number', 2)->sole()->only(['resolved_product_id', 'parsed_quantity', 'raw_notes']))
        ->toBe(['resolved_product_id' => $this->valve->id, 'parsed_quantity' => 25, 'raw_notes' => 'Urgent'])
        ->and(Cache::has($import->firstSeenRowsCacheKey()))->toBeFalse();
    $this->assertDatabaseHas('audit_logs', ['event' => 'bulk_import.finalized', 'auditable_id' => $import->id, 'actor_id' => null]);
});

it('accepts only whole quantities in range', function (string $quantity): void {
    ($this->upload)("sku,quantity\nVALVE-200,{$quantity}\n");

    expect(($this->errors)())->toBe([2 => 'Quantity must be a whole number from 1 to 100,000'])
        ->and(BulkImport::query()->sole()->status)->toBe(BulkImportStatus::Failed);
})->with(['0', '-5', '100001', '2.0', '1e3', '"1,000"', 'ten', '']);

it('finds duplicates across chunks, also when the cached SKU list is gone', function (bool $isCacheLost): void {
    if ($isCacheLost) {
        Event::listen(function (KeyWritten $event): void {
            if (str_ends_with($event->key, ':first_seen_skus')) {
                Cache::forget($event->key);
            }
        });
    }

    $rows = array_map(fn (int $number): string => "MISSING-{$number},1", range(1, 250));

    ($this->upload)("sku,quantity\nVALVE-200,1\n".implode("\n", $rows)."\nvalve-200,2\nPUMP-110,3\n");

    expect(BulkImportRow::query()->count())->toBe(253)
        ->and(($this->errors)())->toMatchArray([2 => null, 253 => 'Duplicate SKU in upload (first seen on row 2)', 254 => null]);
})->with([false, true]);

it('queues chunks as one batch on the imports queue', function (): void {
    Bus::fake();

    ($this->upload)("sku,quantity\n".implode("\n", array_map(fn (int $number): string => "SKU-{$number},1", range(1, 201))));

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->queue() === 'imports'
        && $batch->allowsFailures()
        && $batch->name === 'bulk-import:'.BulkImport::query()->sole()->id
        && $batch->jobs->map(fn (ProcessBulkImportChunkJob $job): int => $job->chunk->rowCount)->all() === [200, 1]);
});

it('changes nothing when a chunk or the final step runs again', function (): void {
    ($this->upload)("sku,quantity\nVALVE-200,1\nNOPE,1\n");
    $import = BulkImport::query()->sole();
    $before = [$import->getAttributes(), BulkImportRow::query()->orderBy('id')->get()->toArray()];

    ProcessBulkImportChunkJob::dispatch($import->id, new CsvChunk(offset: 13, firstRowNumber: 2, rowCount: 2));
    FinalizeBulkImportJob::dispatch($import->id);

    expect([$import->refresh()->getAttributes(), BulkImportRow::query()->orderBy('id')->get()->toArray()])->toBe($before)
        ->and($import->only(['valid_rows', 'failed_rows']))->toBe(['valid_rows' => 1, 'failed_rows' => 1]);
});

it('lists the rows of a chunk that never ran as failed', function (): void {
    Storage::disk('local')->put('bulk-imports/lost.csv', "sku,quantity\nVALVE-200,1\nPUMP-110,2\n");
    $import = BulkImport::factory()->for($this->company)->for($this->vendor)->processing()->create(['file_path' => 'bulk-imports/lost.csv']);
    BulkImportRow::factory()->for($import)->create(['row_number' => 2, 'resolved_product_id' => $this->valve->id]);

    FinalizeBulkImportJob::dispatch($import->id);

    expect(($this->errors)())->toBe([2 => null, 3 => 'Could not be checked. Upload this row again.'])
        ->and($import->refresh()->only(['status', 'valid_rows', 'failed_rows']))
        ->toBe(['status' => BulkImportStatus::CompletedWithWarnings, 'valid_rows' => 1, 'failed_rows' => 1]);
});

it('refuses bad uploads and stores nothing', function (Closure $data, string $field, int $status = 422): void {
    ($this->upload)("sku,quantity\nVALVE-200,1\n", $data->call($this))->assertStatus($status)
        ->when($field !== '', fn ($response) => $response->assertJsonValidationErrorFor($field));

    expect(BulkImport::query()->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'no file' => [fn (): array => ['file' => null], 'file'],
    'too large' => [fn (): array => ['file' => UploadedFile::fake()->create('big.csv', 5_121, 'text/csv')], 'file'],
    'a picture' => [fn (): array => ['file' => UploadedFile::fake()->image('cat.png')], 'file'],
    'broken content' => [fn (): array => ['file' => UploadedFile::fake()->createWithContent('x.csv', "name\nA\n")], 'file'],
    'unknown vendor' => [fn (): array => ['vendor_id' => 0], 'vendor_id'],
    'inactive vendor' => [fn (): array => ['vendor_id' => Vendor::factory()->inactive()->create()->id], ''],
    'vendor with another currency' => [fn (): array => ['vendor_id' => Vendor::factory()->create(['currency' => 'PLN'])->id], ''],
]);

it('turns the valid rows into one draft quote, once', function (): void {
    ($this->upload)("sku,quantity\nVALVE-200,5\nPUMP-110,2\nNOPE,1\n");
    $import = BulkImport::query()->sole();

    $response = $this->post("/bulk-imports/{$import->id}/create-quote");

    $quote = Quote::query()->sole();
    $response->assertRedirect("/quotes/{$quote->id}");
    expect($quote->status)->toBe(QuoteStatus::Draft)
        ->and($quote->created_by)->toBe($this->buyer->id)
        ->and($quote->subtotal_cents)->toBe(7_000)
        ->and($quote->notes)->toBe('Imported from restock.csv')
        ->and($quote->items()->orderBy('id')->pluck('quantity', 'product_id')->all())->toBe([$this->valve->id => 5, $this->pump->id => 2])
        ->and($import->refresh()->resulting_quote_id)->toBe($quote->id);
    $this->assertDatabaseHas('audit_logs', ['event' => 'bulk_import.converted_to_quote', 'auditable_id' => $import->id, 'actor_id' => $this->buyer->id]);

    $this->postJson("/bulk-imports/{$import->id}/create-quote")
        ->assertConflict()
        ->assertJson(['message' => 'Import has already been converted to a quote.']);
    expect(Quote::query()->count())->toBe(1);
});

it('makes no quote from an import without valid rows or still running', function (string $state): void {
    $import = BulkImport::factory()->for($this->company)->for($this->vendor)->{$state}()->create();

    $this->actingAs($this->buyer)->postJson("/bulk-imports/{$import->id}/create-quote")->assertUnprocessable();

    expect(Quote::query()->exists())->toBeFalse();
})->with(['failed', 'processing']);

it('exports the failed rows without live formulas', function (): void {
    ($this->upload)("sku,quantity,notes\nVALVE-200,1,fine\n=HYPERLINK(1),1,\"a \"\"b\"\", c\"\nPUMP-110,-5,+1\n");

    $response = $this->get('/bulk-imports/'.BulkImport::query()->sole()->id.'/errors.csv')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->streamedContent())->toBe(implode("\r\n", [
            'row_number,sku,quantity,notes,error_message',
            '3,\'=HYPERLINK(1),1,"a ""b"", c","Unknown SKU for this vendor"',
            '4,PUMP-110,\'-5,\'+1,"Quantity must be a whole number from 1 to 100,000"',
            '',
        ]));
});

it('refuses an import with more valid rows than a quote can hold', function (): void {
    config(['meridian.max_lines' => 1]);
    ($this->upload)("sku,quantity\nVALVE-200,5\nPUMP-110,2\n");
    $import = BulkImport::query()->sole();

    $this->postJson("/bulk-imports/{$import->id}/create-quote")
        ->assertJsonValidationErrors(['import' => 'A quote can have at most 1 lines. Split the file and upload the parts separately.']);
    $this->postJson('/quotes', ['vendor_id' => $this->vendor->id, 'items' => [
        ['product_id' => $this->valve->id, 'quantity' => 1],
        ['product_id' => $this->pump->id, 'quantity' => 1],
    ]])->assertJsonValidationErrorFor('items');

    expect(Quote::query()->exists())->toBeFalse();
    $this->get("/bulk-imports/{$import->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('maxQuoteLines', 1));
});

it('reaches a final status when one chunk fails', function (): void {
    config(['queue.default' => 'database']);
    Queue::before(function (JobProcessing $event): void {
        $job = unserialize($event->job->payload()['data']['command']);

        if ($job instanceof ProcessBulkImportChunkJob && $job->chunk->firstRowNumber > 2) {
            $event->job->fail(new RuntimeException('The chunk gave up.'));
        }
    });
    ($this->upload)("sku,quantity\nVALVE-200,1\n".implode("\n", array_map(fn (int $number): string => "SKU-{$number},1", range(1, 200))));

    $this->artisan('queue:work', ['--queue' => 'imports,default', '--stop-when-empty' => true, '--memory' => 1024]);

    expect(BulkImport::query()->sole()->only(['status', 'valid_rows', 'failed_rows']))
        ->toBe(['status' => BulkImportStatus::CompletedWithWarnings, 'valid_rows' => 1, 'failed_rows' => 200])
        ->and(($this->errors)()[202])->toBe('Could not be checked. Upload this row again.');
});

it('shows progress while running and filters the rows', function (): void {
    $import = BulkImport::factory()->for($this->company)->for($this->vendor)->processing()->create(['total_rows' => 5]);
    BulkImportRow::factory()->for($import)->create();
    BulkImportRow::factory()->for($import)->invalid()->create();

    $this->actingAs($this->buyer)->get("/bulk-imports/{$import->id}?status=invalid")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('BulkImports/Show')
        ->where('bulkImport.status', 'processing')
        ->where('bulkImport.valid_rows', 1)
        ->where('bulkImport.failed_rows', 1)
        ->has('rows.data', 1)
        ->where('rows.data.0.status', BulkImportRowStatus::Invalid->value));
});

it('keeps imports within the company', function (): void {
    $import = BulkImport::factory()->completed()->create();
    $urls = ["/bulk-imports/{$import->id}", "/bulk-imports/{$import->id}/errors.csv"];

    foreach ($urls as $url) {
        $this->actingAs($this->buyer)->get($url)->assertNotFound();
        $this->actingAs(User::factory()->vendorManager($this->vendor)->create())->get($url)->assertForbidden();
    }

    $this->actingAs($this->buyer)->post("/bulk-imports/{$import->id}/create-quote")->assertNotFound();
    $this->actingAs($this->buyer)->get('/bulk-imports')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('BulkImports/Index')
        ->has('imports.data', 0)
        ->where('vendors', fn (Collection $vendors): bool => $vendors->contains('id', $this->vendor->id)));
    $this->actingAs(User::factory()->financeAdmin()->create())->post('/bulk-imports')->assertForbidden();
});
