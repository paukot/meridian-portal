<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('batch_id', 64)->nullable();
            $table->string('original_filename');
            $table->string('file_path');
            $table->char('delimiter', 1)->default(',');
            $table->string('status', 32);
            $table->integer('total_rows')->default(0);
            $table->integer('valid_rows')->default(0);
            $table->integer('failed_rows')->default(0);
            $table->foreignId('resulting_quote_id')->nullable()->constrained('quotes')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['company_id', 'status', 'created_at']);
        });

        DB::statement('CREATE UNIQUE INDEX bulk_imports_resulting_quote_id_unique ON bulk_imports (resulting_quote_id) WHERE resulting_quote_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_imports');
    }
};
