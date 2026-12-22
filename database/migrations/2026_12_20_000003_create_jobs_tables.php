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
        Schema::create('job_applications', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('company', 120);
            $table->string('role', 150);
            $table->string('url', 500)->nullable();
            $table->string('source', 80)->nullable();
            $table->string('status', 20)->default('saved');
            $table->date('applied_on')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->string('resume_version', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'follow_up_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE job_applications ADD CONSTRAINT job_applications_status_check CHECK (status IN ('saved', 'applied', 'screening', 'interview', 'offer', 'rejected', 'accepted'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
    }
};
