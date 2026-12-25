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
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_number', 32)->unique();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('status', 32);
            $table->char('currency', 3);
            $table->integer('tax_rate_bps');
            $table->bigInteger('subtotal_cents');
            $table->bigInteger('tax_cents');
            $table->bigInteger('total_cents');
            $table->string('pdf_path')->nullable();
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestampsTz();

            $table->index(['company_id', 'status']);
            $table->index(['vendor_id', 'status']);
            $table->index(['status', 'due_at']);
        });

        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_tax_rate_bps_check CHECK (tax_rate_bps BETWEEN 0 AND 10000)');
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_subtotal_cents_check CHECK (subtotal_cents >= 0)');
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_tax_cents_check CHECK (tax_cents >= 0)');
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_total_cents_check CHECK (total_cents >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
