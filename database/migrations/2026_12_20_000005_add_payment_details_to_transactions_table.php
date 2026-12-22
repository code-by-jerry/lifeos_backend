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
        Schema::table('transactions', function (Blueprint $table): void {
            $table->string('payment_method', 20)->nullable()->after('source');
            $table->string('upi_app', 20)->nullable()->after('payment_method');
            $table->string('merchant', 120)->nullable()->after('upi_app');
            $table->string('reference_id', 100)->nullable()->after('merchant');

            $table->index(['user_id', 'reference_id']);
            $table->index(['user_id', 'payment_method']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_payment_method_check CHECK (payment_method IS NULL OR payment_method IN ('upi', 'card', 'cash', 'net_banking', 'auto_debit', 'cheque'))");
            DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_upi_app_check CHECK (upi_app IS NULL OR upi_app IN ('gpay', 'phonepe', 'paytm', 'cred', 'amazon_pay', 'bhim', 'other'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_upi_app_check');
            DB::statement('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_payment_method_check');
        }

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'reference_id']);
            $table->dropIndex(['user_id', 'payment_method']);
            $table->dropColumn(['payment_method', 'upi_app', 'merchant', 'reference_id']);
        });
    }
};
