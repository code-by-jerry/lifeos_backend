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
        Schema::create('loans', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('lender', 120);
            $table->bigInteger('principal');
            $table->unsignedInteger('interest_rate_bps');
            $table->bigInteger('emi_amount');
            $table->unsignedTinyInteger('emi_day');
            $table->unsignedSmallInteger('tenure_months');
            $table->date('start_date');
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'updated_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE loans ADD CONSTRAINT loans_principal_positive CHECK (principal > 0)');
            DB::statement('ALTER TABLE loans ADD CONSTRAINT loans_emi_positive CHECK (emi_amount > 0)');
            DB::statement('ALTER TABLE loans ADD CONSTRAINT loans_emi_day_range CHECK (emi_day BETWEEN 1 AND 31)');
            DB::statement('ALTER TABLE loans ADD CONSTRAINT loans_tenure_positive CHECK (tenure_months > 0)');
            DB::statement("ALTER TABLE loans ADD CONSTRAINT loans_status_check CHECK (status IN ('active', 'closed'))");
        }

        Schema::create('loan_payments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->date('paid_on');
            $table->bigInteger('amount');
            $table->bigInteger('principal_part');
            $table->bigInteger('interest_part');
            $table->timestamps();

            $table->index(['loan_id', 'paid_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE loan_payments ADD CONSTRAINT loan_payments_amount_positive CHECK (amount > 0)');
            DB::statement('ALTER TABLE loan_payments ADD CONSTRAINT loan_payments_split_check CHECK (principal_part >= 0 AND interest_part >= 0 AND principal_part + interest_part = amount)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_payments');
        Schema::dropIfExists('loans');
    }
};
