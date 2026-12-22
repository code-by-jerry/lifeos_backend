<?php

declare(strict_types=1);

use App\Domain\Money\Enums\AccountType;
use App\Domain\Money\Enums\CategoryType;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Budget;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Models\User;

test('upserts budget and computes spent, remaining, and utilization bps', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $account = Account::factory()->for($user)->create();
    $food = Category::factory()->for($user)->create(['name' => 'Food', 'type' => CategoryType::Expense]);

    // Create budget ₹1,000.00 (100000 paise)
    $created = $this->withToken($token)
        ->putJson("/api/v1/budgets/{$food->ulid}/2026-12", [
            'limit_amount' => 100_000,
        ])
        ->assertCreated()
        ->assertJsonPath('data.limit_amount', 100_000)
        ->assertJsonPath('data.spent_amount', 0)
        ->assertJsonPath('data.remaining_amount', 100_000);

    // Update same budget via PUT -> 200
    $this->withToken($token)
        ->putJson("/api/v1/budgets/{$food->ulid}/2026-12", [
            'limit_amount' => 200_000,
        ])
        ->assertOk()
        ->assertJsonPath('data.id', $created->json('data.id'))
        ->assertJsonPath('data.limit_amount', 200_000);

    // ₹500 spent in Dec 2026 (counted)
    Transaction::factory()->for($user)->create([
        'account_id' => $account->id,
        'category_id' => $food->id,
        'type' => TransactionType::Expense,
        'amount' => 50_000,
        'occurred_on' => '2026-12-10',
    ]);

    // Soft-deleted expense (excluded)
    $deleted = Transaction::factory()->for($user)->create([
        'account_id' => $account->id,
        'category_id' => $food->id,
        'type' => TransactionType::Expense,
        'amount' => 30_000,
        'occurred_on' => '2026-12-11',
    ]);
    $deleted->delete();

    // Out-of-month expense (excluded)
    Transaction::factory()->for($user)->create([
        'account_id' => $account->id,
        'category_id' => $food->id,
        'type' => TransactionType::Expense,
        'amount' => 40_000,
        'occurred_on' => '2026-11-30',
    ]);

    // 50000 / 200000 = 25% = 2500 bps
    $this->withToken($token)
        ->getJson('/api/v1/budgets?month=2026-12')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.spent_amount', 50_000)
        ->assertJsonPath('data.0.remaining_amount', 150_000)
        ->assertJsonPath('data.0.utilization_bps', 2500);
});

test('returns accurate monthly summary, spending by category, cash flow, and net worth', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $bank = Account::factory()->for($user)->create([
        'type' => AccountType::Bank,
        'opening_balance' => 500_000, // ₹5,000
    ]);
    $card = Account::factory()->for($user)->create([
        'type' => AccountType::CreditCard,
        'opening_balance' => -100_000, // -₹1,000
    ]);

    $salary = Category::factory()->for($user)->create(['name' => 'Salary', 'type' => CategoryType::Income]);
    $food = Category::factory()->for($user)->create(['name' => 'Food', 'type' => CategoryType::Expense]);
    $rent = Category::factory()->for($user)->create(['name' => 'Rent', 'type' => CategoryType::Expense]);

    Transaction::factory()->for($user)->create([
        'account_id' => $bank->id,
        'category_id' => $salary->id,
        'type' => TransactionType::Income,
        'amount' => 300_000,
        'occurred_on' => '2026-12-01',
    ]);

    Transaction::factory()->for($user)->create([
        'account_id' => $bank->id,
        'category_id' => $rent->id,
        'type' => TransactionType::Expense,
        'amount' => 150_000,
        'occurred_on' => '2026-12-02',
    ]);

    Transaction::factory()->for($user)->create([
        'account_id' => $card->id,
        'category_id' => $food->id,
        'type' => TransactionType::Expense,
        'amount' => 25_000,
        'occurred_on' => '2026-12-02',
    ]);

    // Monthly summary: income 300000, expense 175000, net 125000
    $this->withToken($token)
        ->getJson('/api/v1/reports/monthly-summary?month=2026-12')
        ->assertOk()
        ->assertJsonPath('data.income_amount', 300_000)
        ->assertJsonPath('data.expense_amount', 175_000)
        ->assertJsonPath('data.net_amount', 125_000)
        ->assertJsonPath('data.transaction_count', 3);

    // Spending by category ordered descending: Rent (150000), Food (25000)
    $this->withToken($token)
        ->getJson('/api/v1/reports/spending-by-category?from=2026-12-01&to=2026-12-31')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.category.name', 'Rent')
        ->assertJsonPath('data.0.total_amount', 150_000)
        ->assertJsonPath('data.1.category.name', 'Food')
        ->assertJsonPath('data.1.total_amount', 25_000);

    // Cash flow by day
    $this->withToken($token)
        ->getJson('/api/v1/reports/cash-flow?from=2026-12-01&to=2026-12-31&interval=day')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.period', '2026-12-01')
        ->assertJsonPath('data.0.income_amount', 300_000)
        ->assertJsonPath('data.1.period', '2026-12-02')
        ->assertJsonPath('data.1.expense_amount', 175_000);

    // Net worth: bank = 500000 + 300000 - 150000 = 650000; card = -100000 - 25000 = -125000
    $this->withToken($token)
        ->getJson('/api/v1/reports/net-worth')
        ->assertOk()
        ->assertJsonPath('data.assets_amount', 650_000)
        ->assertJsonPath('data.liabilities_amount', 125_000)
        ->assertJsonPath('data.net_worth_amount', 525_000);
});

test('enforces cross-user isolation on budgets', function (): void {
    $userA = User::factory()->create();
    $categoryA = Category::factory()->for($userA)->create();
    $budgetA = Budget::factory()->for($userA)->create(['category_id' => $categoryA->id]);

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;

    $this->withToken($tokenB)
        ->putJson("/api/v1/budgets/{$categoryA->ulid}/2026-12", ['limit_amount' => 50_000])
        ->assertNotFound();

    $this->withToken($tokenB)
        ->deleteJson('/api/v1/budgets/'.$budgetA->ulid)
        ->assertNotFound();
});
