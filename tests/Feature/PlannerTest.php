<?php

declare(strict_types=1);

use App\Domain\Loans\Models\Loan;
use App\Domain\Planner\Enums\TaskPriority;
use App\Domain\Planner\Enums\TaskStatus;
use App\Domain\Planner\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;

test('creates task, completes recurring task, and spawns next occurrence', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $created = $this->withToken($token)->postJson('/api/v1/tasks', [
        'title' => 'Review daily spending',
        'due_at' => '2026-12-19T16:00:00Z',
        'priority' => 'high',
        'recurrence_rule' => 'daily',
    ])->assertCreated()
        ->assertJsonPath('data.priority', 'high')
        ->assertJsonPath('data.status', 'todo')
        ->assertJsonPath('data.recurrence_rule', 'daily');

    $taskId = $created->json('data.id');

    $completed = $this->withToken($token)
        ->postJson("/api/v1/tasks/{$taskId}/complete")
        ->assertOk()
        ->assertJsonPath('data.task.status', 'done')
        ->assertJsonPath('data.next_task.status', 'todo')
        ->assertJsonPath('data.next_task.due_at', '2026-12-20T16:00:00Z');

    expect($completed->json('data.task.completed_at'))->not->toBeNull()
        ->and($completed->json('data.next_task.id'))->not->toBe($taskId);
});

test('updated_since sync includes soft-deleted tasks', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;
    $since = now()->subMinute()->utc()->toIso8601ZuluString();

    $task = Task::factory()->for($user)->create();

    $this->withToken($token)
        ->deleteJson("/api/v1/tasks/{$task->ulid}")
        ->assertOk();

    $this->withToken($token)
        ->getJson('/api/v1/tasks')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $sync = $this->withToken($token)
        ->getJson('/api/v1/tasks?updated_since='.urlencode($since))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $task->ulid);

    expect($sync->json('data.0.deleted_at'))->not->toBeNull();
});

test('today endpoint aggregates due tasks, overdue tasks, upcoming EMIs, and savings streak', function (): void {
    Carbon::setTestNow('2026-12-19 09:00:00 UTC');

    $user = User::factory()->create(['timezone' => 'Asia/Kolkata']);
    $token = $user->createToken('test')->plainTextToken;

    // Due today
    Task::factory()->for($user)->create([
        'title' => 'Due today task',
        'due_at' => Carbon::parse('2026-12-19 10:00:00 UTC'),
        'priority' => TaskPriority::High,
        'status' => TaskStatus::Todo,
    ]);

    // Overdue
    Task::factory()->for($user)->create([
        'title' => 'Overdue task',
        'due_at' => Carbon::parse('2026-12-17 10:00:00 UTC'),
        'status' => TaskStatus::Todo,
    ]);

    // Completed (excluded)
    Task::factory()->for($user)->create([
        'title' => 'Done task',
        'due_at' => Carbon::parse('2026-12-19 11:00:00 UTC'),
        'status' => TaskStatus::Done,
    ]);

    // EMI due in 3 days (included)
    Loan::factory()->for($user)->create([
        'lender' => 'HDFC Home Loan',
        'emi_day' => 22,
    ]);

    // EMI due in 15 days (excluded)
    Loan::factory()->for($user)->create([
        'lender' => 'Car Loan',
        'emi_day' => 4,
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/today')
        ->assertOk()
        ->assertJsonPath('data.date', '2026-12-19')
        ->assertJsonCount(1, 'data.tasks_due')
        ->assertJsonPath('data.tasks_due.0.title', 'Due today task')
        ->assertJsonCount(1, 'data.overdue_tasks')
        ->assertJsonPath('data.overdue_tasks.0.title', 'Overdue task')
        ->assertJsonCount(1, 'data.emis_due')
        ->assertJsonPath('data.emis_due.0.lender', 'HDFC Home Loan')
        ->assertJsonPath('data.savings_streak.current_streak_weeks', 0);

    Carbon::setTestNow();
});

test('enforces cross-user isolation on tasks', function (): void {
    $userA = User::factory()->create();
    $taskA = Task::factory()->for($userA)->create();

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;

    $this->withToken($tokenB)->getJson("/api/v1/tasks/{$taskA->ulid}")->assertNotFound();
    $this->withToken($tokenB)->patchJson("/api/v1/tasks/{$taskA->ulid}", ['title' => 'Hacked'])->assertNotFound();
    $this->withToken($tokenB)->deleteJson("/api/v1/tasks/{$taskA->ulid}")->assertNotFound();
    $this->withToken($tokenB)->postJson("/api/v1/tasks/{$taskA->ulid}/complete")->assertNotFound();
});
