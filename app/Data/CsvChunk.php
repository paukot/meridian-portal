<?php

declare(strict_types=1);

namespace App\Data;

/**
 * A slice of an uploaded file that one queued job reads.
 */
readonly class CsvChunk
{
    /**
     * @param  int  $offset  Byte position of the first row.
     * @param  int  $firstRowNumber  Counted as a spreadsheet does: the header is row 1.
     * @param  int  $rowCount  Rows with content. Blank rows between them are skipped.
     */
    public function __construct(
        public int $offset,
        public int $firstRowNumber,
        public int $rowCount,
    ) {}
}
