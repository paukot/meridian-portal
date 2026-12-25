<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('order_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('shipped_by')->constrained('users')->restrictOnDelete();
            $table->string('carrier', 100)->nullable();
            $table->string('tracking_number', 128)->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('shipped_at');
            $table->timestampsTz();

            $table->index(['vendor_id', 'shipped_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
