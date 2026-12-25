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
        Schema::create('volume_tiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->integer('min_quantity');
            $table->integer('discount_bps');
            $table->timestampsTz();

            $table->unique(['product_id', 'min_quantity']);
        });

        DB::statement('ALTER TABLE volume_tiers ADD CONSTRAINT volume_tiers_min_quantity_check CHECK (min_quantity >= 2)');
        DB::statement('ALTER TABLE volume_tiers ADD CONSTRAINT volume_tiers_discount_bps_check CHECK (discount_bps > 0 AND discount_bps < 10000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('volume_tiers');
    }
};
