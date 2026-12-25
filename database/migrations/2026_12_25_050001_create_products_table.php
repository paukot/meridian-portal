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
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('sku', 64);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->bigInteger('base_price_cents');
            $table->char('currency', 3);
            $table->integer('stock_on_hand')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['vendor_id', 'sku']);
            $table->index(['vendor_id', 'is_active']);
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_base_price_cents_check CHECK (base_price_cents > 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_stock_on_hand_check CHECK (stock_on_hand >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
