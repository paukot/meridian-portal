<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array SEQUENCES = [
        'seq_quote_number',
        'seq_order_number',
        'seq_shipment_number',
        'seq_invoice_number',
    ];

    /**
     * `migrate:fresh` drops tables but leaves standalone sequences behind, so drop them first to
     * make numbering start at 1 on a fresh database.
     */
    public function up(): void
    {
        foreach (self::SEQUENCES as $sequence) {
            DB::statement("DROP SEQUENCE IF EXISTS {$sequence}");
            DB::statement("CREATE SEQUENCE {$sequence} START 1");
        }
    }

    public function down(): void
    {
        foreach (self::SEQUENCES as $sequence) {
            DB::statement("DROP SEQUENCE IF EXISTS {$sequence}");
        }
    }
};
