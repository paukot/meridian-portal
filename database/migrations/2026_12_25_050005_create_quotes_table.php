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
        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 32);
            $table->char('currency', 3);
            $table->integer('tax_rate_bps');
            $table->bigInteger('subtotal_cents');
            $table->bigInteger('tax_cents');
            $table->bigInteger('total_cents');
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->boolean('auto_approved')->default(false);
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();

            $table->index(['company_id', 'status']);
            $table->index(['vendor_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_tax_rate_bps_check CHECK (tax_rate_bps BETWEEN 0 AND 10000)');
        DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_subtotal_cents_check CHECK (subtotal_cents >= 0)');
        DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_tax_cents_check CHECK (tax_cents >= 0)');
        DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_total_cents_check CHECK (total_cents >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
