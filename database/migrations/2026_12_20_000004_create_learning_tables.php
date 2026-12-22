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
        Schema::create('learning_goals', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->unsignedInteger('target_hours');
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_goals ADD CONSTRAINT learning_goals_target_positive CHECK (target_hours > 0)');
            DB::statement("ALTER TABLE learning_goals ADD CONSTRAINT learning_goals_status_check CHECK (status IN ('active', 'completed', 'archived'))");
        }

        Schema::create('learning_logs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_goal_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('minutes');
            $table->date('studied_on');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['learning_goal_id', 'studied_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_logs ADD CONSTRAINT learning_logs_minutes_positive CHECK (minutes > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_logs');
        Schema::dropIfExists('learning_goals');
    }
};
