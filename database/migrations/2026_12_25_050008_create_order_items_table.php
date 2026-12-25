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
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->string('sku_snapshot', 64);
            $table->string('name_snapshot', 200);
            $table->integer('quantity');
            $table->integer('fulfilled_quantity')->default(0);
            $table->bigInteger('unit_price_cents');
            $table->string('pricing_source', 32);
            $table->bigInteger('applied_rule_id')->nullable();
            $table->bigInteger('line_total_cents');
            $table->timestampsTz();

            $table->unique(['order_id', 'product_id']);
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_unit_price_cents_check CHECK (unit_price_cents > 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_line_total_cents_check CHECK (line_total_cents > 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_fulfilled_quantity_check CHECK (fulfilled_quantity >= 0 AND fulfilled_quantity <= quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
