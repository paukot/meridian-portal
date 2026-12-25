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
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('quote_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('idempotency_key', 128)->nullable();
            $table->foreignId('placed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 32);
            $table->char('currency', 3);
            $table->integer('tax_rate_bps');
            $table->bigInteger('subtotal_cents');
            $table->bigInteger('tax_cents');
            $table->bigInteger('total_cents');
            $table->text('notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('fulfilled_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('expired_at')->nullable();
            $table->timestampsTz();

            $table->index(['company_id', 'status']);
            $table->index(['vendor_id', 'status']);
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_tax_rate_bps_check CHECK (tax_rate_bps BETWEEN 0 AND 10000)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_subtotal_cents_check CHECK (subtotal_cents >= 0)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_tax_cents_check CHECK (tax_cents >= 0)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_total_cents_check CHECK (total_cents >= 0)');
        DB::statement('CREATE UNIQUE INDEX orders_quote_id_unique ON orders (quote_id) WHERE quote_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX orders_company_idempotency_key_unique ON orders (company_id, idempotency_key) WHERE idempotency_key IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
