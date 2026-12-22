<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Planner\Enums\TaskPriority;
use App\Domain\Planner\Enums\TaskStatus;
use App\Domain\Planner\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Task>
 */
final class TaskFactory extends Factory
{
    protected $model = Task::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'parent_task_id' => null,
            'title' => fake()->sentence(4),
            'notes' => null,
            'due_at' => now()->addDay()->utc(),
            'priority' => TaskPriority::Medium,
            'status' => TaskStatus::Todo,
            'completed_at' => null,
            'recurrence_rule' => null,
        ];
    }
}
