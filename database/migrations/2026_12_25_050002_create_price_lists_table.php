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
        Schema::create('price_lists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->timestampTz('valid_from');
            $table->timestampTz('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->index(['vendor_id', 'company_id', 'is_active', 'valid_from', 'valid_until']);
        });

        DB::statement('ALTER TABLE price_lists ADD CONSTRAINT price_lists_validity_check CHECK (valid_until IS NULL OR valid_until > valid_from)');
    }

    public function down(): void
    {
        Schema::dropIfExists('price_lists');
    }
};
