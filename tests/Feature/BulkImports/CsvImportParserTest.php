<?php

declare(strict_types=1);

use App\Data\CsvRow;
use App\Services\CsvImportParser;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->parser = new CsvImportParser;
    $this->write = function (string $content): string {
        Storage::disk('local')->put('orders.csv', $content);

        return Storage::disk('local')->path('orders.csv');
    };

    /** Every row the chunk jobs would read, as `[number, sku, quantity, notes]`. */
    $this->rows = function (string $content): array {
        $path = ($this->write)($content);
        $rows = array_merge(...array_map(fn ($chunk): array => $this->parser->rows($path, $chunk), $this->parser->inspect($path)->chunks));

        return array_map(fn (CsvRow $row): array => array_values((array) $row), $rows);
    };
});

it('reads the formats spreadsheets export', function (string $content): void {
    expect(($this->rows)($content))->toBe([[2, 'VALVE-200', '25', 'Pilne, dziś'], [4, 'PUMP-110', '3', null]]);
})->with([
    'commas' => ["sku,quantity,notes\nvalve-200,25,\"Pilne, dziś\"\n\nPUMP-110,3,\n"],
    'semicolons, byte order mark and Windows line ends' => ["\xEF\xBB\xBFSKU;Quantity;Notes\r\n VALVE-200 ; 25 ;Pilne, dziś\r\n;;\r\nPUMP-110;3;\r\n"],
    'other order, extra columns and no final line end' => ["\"Notes\",Price, QUANTITY ,Sku\n\"Pilne, dziś\",9,25,VALVE-200\n,,,\n,1,3,PUMP-110"],
]);

it('keeps line breaks and quotes inside a cell on one row', function (): void {
    expect(($this->rows)("sku,quantity,notes\nA,1,\"two\nlines \"\"quoted\"\"\"\nB,2,\\\n"))
        ->toBe([[2, 'A', '1', "two\nlines \"quoted\""], [3, 'B', '2', '\\']]);
});

it('splits long files into chunks that join without gaps', function (): void {
    $lines = array_map(fn (int $number): string => "SKU-{$number},1,".($number % 7 === 0 ? "\"a\nb\"" : ''), range(1, 401));
    $path = ($this->write)("sku,quantity,notes\n".implode("\n\n", $lines));
    $summary = $this->parser->inspect($path);

    expect(array_column($summary->chunks, 'rowCount'))->toBe([200, 200, 1])
        ->and($summary->rowCount)->toBe(401)
        ->and(array_column($this->parser->rows($path, $summary->chunks[1]), 'number'))->toBe(range(402, 800, 2))
        ->and($this->parser->rows($path, $summary->chunks[2]))->toEqual([new CsvRow(802, 'SKU-401', '1', null)]);
});

it('remembers where each SKU came first', function (): void {
    $path = ($this->write)("sku,quantity\na,1\n123,1\nA,2\n123,5\n,1\n");

    expect($this->parser->inspect($path)->firstSeenRows)->toBe(['A' => 2, 123 => 3]);
});

it('rejects files it cannot import', function (string $content, string $message): void {
    config(['meridian.bulk_import_max_rows' => 2]);

    expect(fn () => $this->parser->inspect(($this->write)($content)))->toThrow(ValidationException::class, $message);
})->with([
    'empty' => ['', 'must name the columns'],
    'no quantity column' => ["sku,amount\nA,1\n", 'must name the columns'],
    'tabs' => ["sku\tquantity\nA\t1\n", 'must name the columns'],
    'only a header' => ["sku,quantity\n\n,\n", 'no rows'],
    'too many rows' => ["sku,quantity\nA,1\nB,1\nC,1\n", 'more than 2 rows'],
    'Windows-1250 text' => ["sku,quantity,notes\nA,1,dzi\x9C\n", 'Row 2 has unreadable characters'],
    'null bytes' => ["sku,quantity\nA\0,1\n", 'Row 2 has unreadable characters'],
]);
