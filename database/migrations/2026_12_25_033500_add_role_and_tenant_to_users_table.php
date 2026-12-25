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
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 32);
            $table->foreignId('company_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);

            $table->index(['role', 'is_active']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE users ADD CONSTRAINT users_role_tenant_check CHECK (
                (role = 'buyer' AND company_id IS NOT NULL AND vendor_id IS NULL) OR
                (role = 'vendor_manager' AND vendor_id IS NOT NULL AND company_id IS NULL) OR
                (role = 'finance_admin' AND company_id IS NULL AND vendor_id IS NULL)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_tenant_check');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role', 'is_active']);
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
