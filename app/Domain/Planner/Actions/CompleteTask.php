<?php

declare(strict_types=1);

namespace App\Domain\Planner\Actions;

use App\Domain\Planner\Enums\TaskStatus;
use App\Domain\Planner\Models\Task;
use App\Domain\Planner\Services\RecurrenceService;
use Illuminate\Support\Facades\DB;

final class CompleteTask
{
    public function __construct(
        private readonly RecurrenceService $recurrenceService,
    ) {}

    /**
     * @return array{task: Task, next_task: Task|null}
     */
    public function handle(Task $task): array
    {
        return DB::transaction(function () use ($task): array {
            $wasDone = $task->status === TaskStatus::Done;

            $task->forceFill([
                'status' => TaskStatus::Done,
                'completed_at' => $task->completed_at ?? now()->utc(),
            ])->save();

            $nextTask = null;

            if (! $wasDone && $task->recurrence_rule !== null) {
                $nextDueAt = $this->recurrenceService->nextDueAt($task->due_at, $task->recurrence_rule);

                $next = new Task;
                $next->user_id = $task->user_id;
                $next->parent_task_id = $task->parent_task_id ?? $task->id;
                $next->title = $task->title;
                $next->notes = $task->notes;
                $next->due_at = $nextDueAt;
                $next->priority = $task->priority;
                $next->status = TaskStatus::Todo;
                $next->recurrence_rule = $task->recurrence_rule;
                $next->save();

                $nextTask = $next;
            }

            return [
                'task' => $task,
                'next_task' => $nextTask,
            ];
        });
    }
}
