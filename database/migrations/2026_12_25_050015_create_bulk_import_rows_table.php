<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bulk_import_id')->constrained()->cascadeOnDelete();
            $table->integer('row_number');
            $table->string('raw_sku', 128);
            $table->string('raw_quantity', 64);
            $table->string('raw_notes', 500)->nullable();
            $table->foreignId('resolved_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->integer('parsed_quantity')->nullable();
            $table->string('status', 32);
            $table->string('error_message')->nullable();
            $table->timestampTz('created_at');

            $table->unique(['bulk_import_id', 'row_number']);
            $table->index(['bulk_import_id', 'status', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_import_rows');
    }
};
