<?php

declare(strict_types=1);

use App\Domain\Work\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

test('starts and stops a single running timer and rejects a second concurrent timer', function (): void {
    Carbon::setTestNow('2026-12-20 09:00:00 UTC');

    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $projectRes = $this->withToken($token)->postJson('/api/v1/projects', [
        'name' => 'Client Website',
        'color' => '#0f766e',
        'hourly_rate_amount' => 150_000,
        'is_billable' => true,
    ])->assertCreated();

    $projectId = $projectRes->json('data.id');

    $started = $this->withToken($token)->postJson('/api/v1/time/start', [
        'project_id' => $projectId,
        'note' => 'API work',
    ])->assertCreated()
        ->assertJsonPath('data.is_running', true)
        ->assertJsonPath('data.billable', true);

    // Second concurrent timer is rejected with 409
    $this->withToken($token)->postJson('/api/v1/time/start', [
        'project_id' => $projectId,
    ])->assertConflict();

    // Advance 90 minutes and stop timer
    Carbon::setTestNow('2026-12-20 10:30:00 UTC');

    $this->withToken($token)->postJson('/api/v1/time/stop')
        ->assertOk()
        ->assertJsonPath('data.id', $started->json('data.id'))
        ->assertJsonPath('data.is_running', false)
        ->assertJsonPath('data.duration_seconds', 5400);

    // Summary shows 5400 billable seconds
    $this->withToken($token)
        ->getJson('/api/v1/time/summary?from=2026-12-20&to=2026-12-20')
        ->assertOk()
        ->assertJsonPath('data.total_seconds', 5400)
        ->assertJsonPath('data.billable_seconds', 5400)
        ->assertJsonCount(1, 'data.by_project');

    Carbon::setTestNow();
});

test('creates manual time entry and enforces cross-user isolation', function (): void {
    $userA = User::factory()->create();
    $tokenA = $userA->createToken('a')->plainTextToken;
    $projectA = Project::query()->forceCreate([
        'ulid' => (string) Str::ulid(),
        'user_id' => $userA->id,
        'name' => 'Secret Project',
        'is_billable' => false,
        'status' => 'active',
    ]);

    $entry = $this->withToken($tokenA)->postJson('/api/v1/time-entries', [
        'project_id' => $projectA->ulid,
        'started_at' => '2026-12-20T06:00:00Z',
        'ended_at' => '2026-12-20T07:00:00Z',
    ])->assertCreated()
        ->assertJsonPath('data.duration_seconds', 3600);

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;
    $this->app['auth']->forgetGuards();

    $this->withToken($tokenB)->patchJson("/api/v1/projects/{$projectA->ulid}", ['name' => 'Hacked'])->assertNotFound();
    $this->withToken($tokenB)->deleteJson("/api/v1/projects/{$projectA->ulid}")->assertNotFound();
    $this->withToken($tokenB)->deleteJson("/api/v1/time-entries/{$entry->json('data.id')}")->assertNotFound();
});
