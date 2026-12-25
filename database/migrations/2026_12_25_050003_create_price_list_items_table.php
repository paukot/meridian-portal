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
        Schema::create('price_list_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained()->cascadeOnDelete();
            $table->bigInteger('unit_price_cents');
            $table->timestampsTz();

            $table->unique(['price_list_id', 'product_id']);
        });

        DB::statement('ALTER TABLE price_list_items ADD CONSTRAINT price_list_items_unit_price_cents_check CHECK (unit_price_cents > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_items');
    }
};
