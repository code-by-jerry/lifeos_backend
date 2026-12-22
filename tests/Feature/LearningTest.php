<?php

declare(strict_types=1);

use App\Models\User;

test('tracks study logs and auto-completes learning goal when target reached', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $goal = $this->withToken($token)->postJson('/api/v1/learning-goals', [
        'title' => 'AWS Solutions Architect',
        'target_hours' => 2,
    ])->assertCreated()
        ->assertJsonPath('data.target_minutes', 120)
        ->assertJsonPath('data.status', 'active');

    $goalId = $goal->json('data.id');

    $this->withToken($token)->postJson("/api/v1/learning-goals/{$goalId}/logs", [
        'minutes' => 60,
        'studied_on' => '2026-12-20',
    ])->assertCreated()
        ->assertJsonPath('data.goal_logged_minutes', 60)
        ->assertJsonPath('data.goal_status', 'active');

    $this->withToken($token)->postJson("/api/v1/learning-goals/{$goalId}/logs", [
        'minutes' => 60,
        'studied_on' => '2026-12-20',
    ])->assertCreated()
        ->assertJsonPath('data.goal_logged_minutes', 120)
        ->assertJsonPath('data.goal_status', 'completed');

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;
    $this->app['auth']->forgetGuards();

    $this->withToken($tokenB)->deleteJson("/api/v1/learning-goals/{$goalId}")->assertNotFound();
});
