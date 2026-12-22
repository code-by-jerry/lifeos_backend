<?php

declare(strict_types=1);

use App\Domain\Money\Models\Account;
use App\Domain\Savings\Enums\SavingsGoalStatus;
use App\Domain\Savings\Models\SavingsContribution;
use App\Domain\Savings\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

test('creates savings goal, records linked contribution, blocks direct edit, and auto-achieves goal', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $bank = Account::factory()->for($user)->create(['opening_balance' => 200_000]);

    $goalResponse = $this->withToken($token)->postJson('/api/v1/savings-goals', [
        'name' => 'Emergency Fund',
        'target_amount' => 100_000, // ₹1,000
        'target_date' => '2027-06-30',
    ])->assertCreated()
        ->assertJsonPath('data.saved_amount', 0)
        ->assertJsonPath('data.progress_bps', 0)
        ->assertJsonPath('data.status', 'active');

    $goalId = $goalResponse->json('data.id');

    // First contribution ₹500 (50000 paise) linked to bank
    $first = $this->withToken($token)->postJson("/api/v1/savings-goals/{$goalId}/contributions", [
        'amount' => 50_000,
        'contributed_on' => now()->toDateString(),
        'account_id' => $bank->ulid,
        'note' => 'Weekly save',
    ])->assertCreated()
        ->assertJsonPath('data.goal_saved_amount', 50_000)
        ->assertJsonPath('data.goal_status', 'active');

    $linkedTransactionId = $first->json('data.transaction_id');
    expect($linkedTransactionId)->not->toBeNull();

    // Direct edit on linked transaction blocked with 409
    $this->withToken($token)
        ->patchJson("/api/v1/transactions/{$linkedTransactionId}", ['amount' => 100])
        ->assertConflict();

    // Bank balance dropped by ₹500
    $this->withToken($token)
        ->getJson("/api/v1/accounts/{$bank->ulid}")
        ->assertOk()
        ->assertJsonPath('data.balance', 150_000);

    // Second contribution ₹500 reaches target -> status becomes achieved
    $this->withToken($token)->postJson("/api/v1/savings-goals/{$goalId}/contributions", [
        'amount' => 50_000,
        'contributed_on' => now()->toDateString(),
    ])->assertCreated()
        ->assertJsonPath('data.goal_saved_amount', 100_000)
        ->assertJsonPath('data.goal_status', 'achieved');

    $this->withToken($token)
        ->getJson("/api/v1/savings-goals/{$goalId}")
        ->assertOk()
        ->assertJsonPath('data.progress_bps', 10_000)
        ->assertJsonPath('data.status', SavingsGoalStatus::Achieved->value);
});

test('computes weekly savings streak accurately', function (): void {
    Carbon::setTestNow('2026-12-19 10:00:00');

    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $goal = SavingsGoal::factory()->for($user)->create();

    // 3 consecutive weeks ending this week
    foreach ([0, 1, 2] as $weeksAgo) {
        SavingsContribution::query()->forceCreate([
            'ulid' => (string) Str::ulid(),
            'user_id' => $user->id,
            'savings_goal_id' => $goal->id,
            'amount' => 50_000,
            'contributed_on' => now()->subWeeks($weeksAgo)->toDateString(),
        ]);
    }

    $this->withToken($token)
        ->getJson('/api/v1/savings/streak')
        ->assertOk()
        ->assertJsonPath('data.current_streak_weeks', 3)
        ->assertJsonPath('data.longest_streak_weeks', 3)
        ->assertJsonPath('data.contributed_this_week', true)
        ->assertJsonPath('data.total_contributed_amount', 150_000);

    Carbon::setTestNow();
});

test('enforces cross-user isolation on savings goals', function (): void {
    $userA = User::factory()->create();
    $goalA = SavingsGoal::factory()->for($userA)->create();

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;

    $this->withToken($tokenB)->getJson("/api/v1/savings-goals/{$goalA->ulid}")->assertNotFound();
    $this->withToken($tokenB)->patchJson("/api/v1/savings-goals/{$goalA->ulid}", ['name' => 'Hacked'])->assertNotFound();
    $this->withToken($tokenB)->deleteJson("/api/v1/savings-goals/{$goalA->ulid}")->assertNotFound();
    $this->withToken($tokenB)->getJson("/api/v1/savings-goals/{$goalA->ulid}/contributions")->assertNotFound();
    $this->withToken($tokenB)->postJson("/api/v1/savings-goals/{$goalA->ulid}/contributions", [
        'amount' => 50_000,
        'contributed_on' => '2026-12-19',
    ])->assertNotFound();
});
