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
        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 160)->unique();
            $table->string('tax_id', 64)->unique();
            $table->char('currency', 3);
            $table->integer('default_tax_rate_bps')->default(2300);
            $table->smallInteger('default_payment_terms_days')->default(30);
            $table->jsonb('billing_address_json');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE vendors ADD CONSTRAINT vendors_default_tax_rate_bps_check CHECK (default_tax_rate_bps BETWEEN 0 AND 10000)');
        DB::statement('ALTER TABLE vendors ADD CONSTRAINT vendors_default_payment_terms_days_check CHECK (default_payment_terms_days > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vendors');
    }
};
