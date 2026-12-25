<?php

declare(strict_types=1);

namespace App\Enums;

enum BulkImportRowStatus: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
}
