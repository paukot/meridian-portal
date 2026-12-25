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
        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->integer('quantity');
            $table->integer('consumed_quantity')->default(0);
            $table->string('status', 32);
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();

            $table->index(['product_id', 'status', 'expires_at']);
            $table->index(['status', 'expires_at']);
            $table->index(['order_id', 'status']);
        });

        DB::statement('ALTER TABLE stock_reservations ADD CONSTRAINT stock_reservations_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE stock_reservations ADD CONSTRAINT stock_reservations_consumed_check CHECK (consumed_quantity >= 0 AND consumed_quantity <= quantity)');
        DB::statement("ALTER TABLE stock_reservations ADD CONSTRAINT stock_reservations_active_expiry_check CHECK ((status = 'active' AND expires_at IS NOT NULL) OR status != 'active')");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};
