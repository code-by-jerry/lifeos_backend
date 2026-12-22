<?php

declare(strict_types=1);

use App\Models\User;

test('manages job application pipeline and enforces cross-user isolation', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $app = $this->withToken($token)->postJson('/api/v1/job-applications', [
        'company' => 'Stripe',
        'role' => 'Senior Backend Engineer',
        'status' => 'applied',
        'applied_on' => '2026-12-18',
        'follow_up_on' => '2026-12-25',
        'resume_version' => 'v3-backend',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'applied');

    $appId = $app->json('data.id');

    $this->withToken($token)
        ->patchJson("/api/v1/job-applications/{$appId}", ['status' => 'interview'])
        ->assertOk()
        ->assertJsonPath('data.status', 'interview');

    $this->withToken($token)
        ->getJson('/api/v1/job-applications?filter[status]=interview')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;
    $this->app['auth']->forgetGuards();

    $this->withToken($tokenB)->getJson("/api/v1/job-applications/{$appId}")->assertNotFound();
    $this->withToken($tokenB)->deleteJson("/api/v1/job-applications/{$appId}")->assertNotFound();
});
