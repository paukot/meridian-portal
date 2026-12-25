<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\CsvChunk;
use App\Data\CsvImportSummary;
use App\Data\CsvRow;
use Generator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileObject;

/**
 * Reads order files one row at a time, so a large file never sits in memory.
 */
class CsvImportParser
{
    private const string BOM = "\xEF\xBB\xBF";

    private const int ROWS_PER_CHUNK = 200;

    /**
     * Check the whole file once and split it into chunks.
     *
     * @throws ValidationException when the file cannot be imported.
     */
    public function inspect(string $path): CsvImportSummary
    {
        $maxRows = config()->integer('meridian.bulk_import_max_rows');
        $file = new SplFileObject($path, 'rb');

        [$delimiter, $columns] = $this->readHeader($file);
        $chunks = [];
        $firstSeenRows = [];
        $rowCount = 0;
        $rowsInChunk = 0;
        $chunkOffset = 0;
        $chunkFirstRow = 0;

        foreach ($this->read($file, $delimiter, $columns, 2) as $offset => $row) {
            if (++$rowCount > $maxRows) {
                $this->reject('The file has more than '.number_format($maxRows).' rows. Split it into smaller files.');
            }

            if ($rowsInChunk === 0) {
                $chunkOffset = $offset;
                $chunkFirstRow = $row->number;
            }

            if ($row->sku !== '') {
                $firstSeenRows[$row->sku] ??= $row->number;
            }

            if (++$rowsInChunk === self::ROWS_PER_CHUNK) {
                $chunks[] = new CsvChunk($chunkOffset, $chunkFirstRow, $rowsInChunk);
                $rowsInChunk = 0;
            }
        }

        if ($rowsInChunk > 0) {
            $chunks[] = new CsvChunk($chunkOffset, $chunkFirstRow, $rowsInChunk);
        }

        if ($rowCount === 0) {
            $this->reject('The file has no rows below the header.');
        }

        return new CsvImportSummary($delimiter, $rowCount, $chunks, $firstSeenRows);
    }

    /**
     * @return list<CsvRow>
     */
    public function rows(string $path, CsvChunk $chunk): array
    {
        $file = new SplFileObject($path, 'rb');

        [$delimiter, $columns] = $this->readHeader($file);
        $file->fseek($chunk->offset);
        $rows = [];

        foreach ($this->read($file, $delimiter, $columns, $chunk->firstRowNumber) as $row) {
            $rows[] = $row;

            if (count($rows) === $chunk->rowCount) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Skip a byte order mark, find the delimiter and leave the file at the first data row.
     *
     * @return array{string, array{sku: int, quantity: int, notes: int|null}}
     */
    private function readHeader(SplFileObject $file): array
    {
        $start = $file->fread(3) === self::BOM ? 3 : 0;

        foreach ([',', ';'] as $delimiter) {
            $file->fseek($start);
            $names = array_map(
                fn (?string $name): string => Str::lower(trim((string) $name)),
                $file->fgetcsv($delimiter, '"', '') ?: [],
            );
            $sku = array_search('sku', $names, true);
            $quantity = array_search('quantity', $names, true);
            $notes = array_search('notes', $names, true);

            if (is_int($sku) && is_int($quantity)) {
                return [$delimiter, ['sku' => $sku, 'quantity' => $quantity, 'notes' => is_int($notes) ? $notes : null]];
            }
        }

        $this->reject('The first row must name the columns "sku" and "quantity", separated by commas or semicolons.');
    }

    /**
     * @param  array{sku: int, quantity: int, notes: int|null}  $columns
     * @return Generator<int, CsvRow> Rows with content, keyed by byte offset.
     */
    private function read(SplFileObject $file, string $delimiter, array $columns, int $rowNumber): Generator
    {
        for ($offset = (int) $file->ftell(); is_array($cells = $file->fgetcsv($delimiter, '"', '')); $offset = (int) $file->ftell(), $rowNumber++) {
            $text = implode('', $cells);

            if (trim($text) === '') {
                continue;
            }

            // PostgreSQL stores neither broken UTF-8 nor null bytes, which UTF-16 files are full of.
            if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
                $this->reject("Row {$rowNumber} has unreadable characters. Save the file as \"CSV UTF-8\" and upload it again.");
            }

            $notes = $columns['notes'] === null ? '' : mb_trim($cells[$columns['notes']] ?? '');

            yield $offset => new CsvRow(
                $rowNumber,
                Str::upper(mb_trim($cells[$columns['sku']] ?? '')),
                mb_trim($cells[$columns['quantity']] ?? ''),
                $notes === '' ? null : $notes,
            );
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
