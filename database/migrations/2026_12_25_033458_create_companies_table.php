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
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('tax_id', 64)->unique();
            $table->jsonb('billing_address_json');
            $table->char('currency', 3);
            $table->bigInteger('credit_limit_cents')->default(0);
            $table->boolean('auto_approve_within_credit')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE companies ADD CONSTRAINT companies_credit_limit_cents_check CHECK (credit_limit_cents >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
