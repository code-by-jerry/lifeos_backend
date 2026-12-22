<?php

declare(strict_types=1);

use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Models\Loan;
use App\Domain\Money\Models\Account;
use App\Models\User;

test('creates loan, computes EMI automatically, and returns amortization schedule', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $response = $this->withToken($token)->postJson('/api/v1/loans', [
        'lender' => 'ICICI Bank',
        'principal' => 10_000_000,
        'interest_rate_bps' => 1200,
        'emi_day' => 5,
        'tenure_months' => 12,
        'start_date' => '2026-01-05',
    ])->assertCreated();

    $loanId = $response->json('data.id');
    expect($response->json('data.emi_amount'))->toBe(888_488)
        ->and($response->json('data.outstanding_balance'))->toBe(10_000_000);

    $this->withToken($token)
        ->getJson("/api/v1/loans/{$loanId}/schedule")
        ->assertOk()
        ->assertJsonPath('data.principal_amount', 10_000_000)
        ->assertJsonCount(12, 'data.schedule');
});

test('records loan payment with linked transaction, blocks direct edit, and auto-closes on payoff', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $bank = Account::factory()->for($user)->create(['opening_balance' => 2_000_000]);

    $loan = Loan::factory()->for($user)->create([
        'lender' => 'Axis Bank',
        'principal' => 1_000_000, // ₹10,000
        'interest_rate_bps' => 1200, // 1%/month = ₹100 first month
        'emi_amount' => 500_000,
        'tenure_months' => 2,
    ]);

    // Partial payment ₹5,000 -> ₹100 interest, ₹4,900 principal, remaining ₹5,100
    $payment = $this->withToken($token)->postJson("/api/v1/loans/{$loan->ulid}/payments", [
        'amount' => 500_000,
        'paid_on' => '2026-12-05',
        'account_id' => $bank->ulid,
    ])->assertCreated()
        ->assertJsonPath('data.interest_part', 10_000)
        ->assertJsonPath('data.principal_part', 490_000)
        ->assertJsonPath('data.outstanding_balance', 510_000)
        ->assertJsonPath('data.loan_status', 'active');

    $linkedTransactionId = $payment->json('data.transaction_id');
    expect($linkedTransactionId)->not->toBeNull();

    // Direct edit on linked transaction is blocked with 409 conflict
    $this->withToken($token)
        ->patchJson("/api/v1/transactions/{$linkedTransactionId}", ['amount' => 100])
        ->assertConflict();

    // Bank balance decreased by ₹5,000
    $this->withToken($token)
        ->getJson("/api/v1/accounts/{$bank->ulid}")
        ->assertOk()
        ->assertJsonPath('data.balance', 1_500_000);

    // Final payoff closes the loan automatically (₹5,100 principal + ₹51 interest)
    $this->withToken($token)->postJson("/api/v1/loans/{$loan->ulid}/payments", [
        'amount' => 515_100,
        'paid_on' => '2026-12-20',
    ])->assertCreated()
        ->assertJsonPath('data.outstanding_balance', 0)
        ->assertJsonPath('data.loan_status', 'closed');

    expect($loan->fresh()?->status)->toBe(LoanStatus::Closed);
});

test('compares avalanche and snowball payoff plans and reflects loans in net worth', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    Account::factory()->for($user)->create(['opening_balance' => 10_000_000]);

    // Smaller loan at lower rate
    Loan::factory()->for($user)->create([
        'lender' => 'Low Rate Small',
        'principal' => 2_000_000,
        'interest_rate_bps' => 800,
        'emi_amount' => 200_000,
        'tenure_months' => 12,
    ]);

    // Larger loan at higher rate
    Loan::factory()->for($user)->create([
        'lender' => 'High Rate Big',
        'principal' => 5_000_000,
        'interest_rate_bps' => 1800,
        'emi_amount' => 300_000,
        'tenure_months' => 24,
    ]);

    $avalanche = $this->withToken($token)
        ->getJson('/api/v1/loans/payoff-plan?strategy=avalanche&extra=200000')
        ->assertOk()
        ->assertJsonPath('data.strategy', 'avalanche');

    $snowball = $this->withToken($token)
        ->getJson('/api/v1/loans/payoff-plan?strategy=snowball&extra=200000')
        ->assertOk()
        ->assertJsonPath('data.strategy', 'snowball');

    expect($avalanche->json('data.total_interest_amount'))
        ->toBeLessThanOrEqual($snowball->json('data.total_interest_amount'));

    // Net worth = 10,000,000 assets - 7,000,000 loans = 3,000,000
    $this->withToken($token)
        ->getJson('/api/v1/reports/net-worth')
        ->assertOk()
        ->assertJsonPath('data.assets_amount', 10_000_000)
        ->assertJsonPath('data.loan_liabilities_amount', 7_000_000)
        ->assertJsonPath('data.net_worth_amount', 3_000_000);
});

test('enforces cross-user isolation on loans', function (): void {
    $userA = User::factory()->create();
    $loanA = Loan::factory()->for($userA)->create();

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;

    $this->withToken($tokenB)->getJson("/api/v1/loans/{$loanA->ulid}")->assertNotFound();
    $this->withToken($tokenB)->getJson("/api/v1/loans/{$loanA->ulid}/schedule")->assertNotFound();
    $this->withToken($tokenB)->patchJson("/api/v1/loans/{$loanA->ulid}", ['lender' => 'Hacked'])->assertNotFound();
    $this->withToken($tokenB)->deleteJson("/api/v1/loans/{$loanA->ulid}")->assertNotFound();
    $this->withToken($tokenB)->postJson("/api/v1/loans/{$loanA->ulid}/payments", [
        'amount' => 10_000,
        'paid_on' => '2026-12-05',
    ])->assertNotFound();
});
