<?php

declare(strict_types=1);

use App\Domain\Money\Enums\AccountType;
use App\Domain\Money\Enums\CategoryType;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Models\User;

test('registration seeds default cash account and copied categories for the user', function (): void {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Maya',
        'email' => 'maya@example.com',
        'password' => 'strong-password-123',
        'password_confirmation' => 'strong-password-123',
    ])->assertCreated();

    $token = $response->json('data.token');

    $this->withToken($token)
        ->getJson('/api/v1/accounts')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Cash')
        ->assertJsonPath('data.0.type', 'cash')
        ->assertJsonPath('data.0.balance', 0);

    $this->withToken($token)
        ->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonCount(15, 'data');
});

test('computes account balances accurately across income, expense, and single-row transfers', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $bank = Account::factory()->for($user)->create([
        'name' => 'HDFC Bank',
        'type' => AccountType::Bank,
        'opening_balance' => 100_000, // ₹1,000.00
    ]);

    $cash = Account::factory()->for($user)->create([
        'name' => 'Cash',
        'type' => AccountType::Cash,
        'opening_balance' => 20_000, // ₹200.00
    ]);

    $salary = Category::factory()->for($user)->create(['name' => 'Salary', 'type' => CategoryType::Income]);
    $food = Category::factory()->for($user)->create(['name' => 'Food', 'type' => CategoryType::Expense]);

    // +₹500 income to bank
    $this->withToken($token)->postJson('/api/v1/transactions', [
        'account_id' => $bank->ulid,
        'category_id' => $salary->ulid,
        'type' => 'income',
        'amount' => 50_000,
        'occurred_on' => '2026-12-01',
    ])->assertCreated();

    // -₹120 expense from bank
    $this->withToken($token)->postJson('/api/v1/transactions', [
        'account_id' => $bank->ulid,
        'category_id' => $food->ulid,
        'type' => 'expense',
        'amount' => 12_000,
        'occurred_on' => '2026-12-02',
    ])->assertCreated();

    // Transfer ₹300 from bank -> cash
    $this->withToken($token)->postJson('/api/v1/transactions', [
        'account_id' => $bank->ulid,
        'transfer_account_id' => $cash->ulid,
        'type' => 'transfer',
        'amount' => 30_000,
        'occurred_on' => '2026-12-03',
    ])->assertCreated();

    // Expected: bank = 100000 + 50000 - 12000 - 30000 = 108000; cash = 20000 + 30000 = 50000
    $this->withToken($token)
        ->getJson('/api/v1/accounts/'.$bank->ulid)
        ->assertOk()
        ->assertJsonPath('data.balance', 108_000);

    $this->withToken($token)
        ->getJson('/api/v1/accounts/'.$cash->ulid)
        ->assertOk()
        ->assertJsonPath('data.balance', 50_000);
});

test('idempotency key replays identical request and rejects mismatched payload with 409', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;
    $account = Account::factory()->for($user)->create();

    $payload = [
        'account_id' => $account->ulid,
        'type' => 'expense',
        'amount' => 25_000,
        'occurred_on' => '2026-12-10',
        'note' => 'Lunch',
    ];

    $first = $this->withToken($token)
        ->withHeader('Idempotency-Key', 'txn-key-001')
        ->postJson('/api/v1/transactions', $payload)
        ->assertCreated();

    $second = $this->withToken($token)
        ->withHeader('Idempotency-Key', 'txn-key-001')
        ->postJson('/api/v1/transactions', $payload)
        ->assertCreated()
        ->assertHeader('Idempotency-Replayed', 'true');

    expect($first->json('data.id'))->toBe($second->json('data.id'))
        ->and(Transaction::query()->where('user_id', $user->id)->count())->toBe(1);

    // Same key with different payload -> 409 conflict
    $this->withToken($token)
        ->withHeader('Idempotency-Key', 'txn-key-001')
        ->postJson('/api/v1/transactions', [
            ...$payload,
            'amount' => 99_999,
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'conflict');
});

test('blocks direct edit or delete on loan-linked transactions', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $account = Account::factory()->for($user)->create();

    $transaction = Transaction::factory()->for($user)->create([
        'account_id' => $account->id,
        'category_id' => null,
        'loan_id' => 42,
        'type' => TransactionType::Expense,
        'amount' => 120_000,
    ]);

    $this->withToken($token)
        ->patchJson('/api/v1/transactions/'.$transaction->ulid, ['amount' => 100_000])
        ->assertConflict()
        ->assertJsonPath('error.code', 'conflict');

    $this->withToken($token)
        ->deleteJson('/api/v1/transactions/'.$transaction->ulid)
        ->assertConflict()
        ->assertJsonPath('error.code', 'conflict');
});

test('updated_since sync includes soft-deleted transactions', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;
    $account = Account::factory()->for($user)->create();

    $since = now()->subMinute()->utc()->toIso8601ZuluString();

    $transaction = Transaction::factory()->for($user)->create([
        'account_id' => $account->id,
        'category_id' => null,
    ]);

    $this->withToken($token)
        ->deleteJson('/api/v1/transactions/'.$transaction->ulid)
        ->assertOk();

    // Regular list excludes soft-deleted row
    $this->withToken($token)
        ->getJson('/api/v1/transactions')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Sync list includes soft-deleted row with deleted_at set
    $syncResponse = $this->withToken($token)
        ->getJson('/api/v1/transactions?updated_since='.urlencode($since))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $transaction->ulid);

    expect($syncResponse->json('data.0.deleted_at'))->not->toBeNull();
});

test('prevents deleting a category that is referenced by transactions', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $account = Account::factory()->for($user)->create();
    $category = Category::factory()->for($user)->create();

    Transaction::factory()->for($user)->create([
        'account_id' => $account->id,
        'category_id' => $category->id,
    ]);

    $this->withToken($token)
        ->deleteJson('/api/v1/categories/'.$category->ulid)
        ->assertConflict()
        ->assertJsonPath('error.code', 'conflict');
});

test('archives an account on delete when it has transactions and deletes when empty', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $used = Account::factory()->for($user)->create(['name' => 'Used']);
    $empty = Account::factory()->for($user)->create(['name' => 'Empty']);

    Transaction::factory()->for($user)->create([
        'account_id' => $used->id,
        'category_id' => null,
    ]);

    $this->withToken($token)
        ->deleteJson('/api/v1/accounts/'.$used->ulid)
        ->assertOk()
        ->assertJsonPath('data.is_archived', true);

    $this->withToken($token)
        ->deleteJson('/api/v1/accounts/'.$empty->ulid)
        ->assertOk();

    expect($used->fresh()?->is_archived)->toBeTrue()
        ->and($empty->fresh()?->deleted_at)->not->toBeNull();
});

test('enforces strict cross-user isolation on accounts, categories, and transactions', function (): void {
    $userA = User::factory()->create();
    $accountA = Account::factory()->for($userA)->create();
    $categoryA = Category::factory()->for($userA)->create();
    $transactionA = Transaction::factory()->for($userA)->create([
        'account_id' => $accountA->id,
        'category_id' => $categoryA->id,
    ]);

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;

    $this->withToken($tokenB)->getJson('/api/v1/accounts/'.$accountA->ulid)->assertNotFound();
    $this->withToken($tokenB)->patchJson('/api/v1/accounts/'.$accountA->ulid, ['name' => 'Hacked'])->assertNotFound();
    $this->withToken($tokenB)->deleteJson('/api/v1/accounts/'.$accountA->ulid)->assertNotFound();

    $this->withToken($tokenB)->patchJson('/api/v1/categories/'.$categoryA->ulid, ['name' => 'Hacked'])->assertNotFound();
    $this->withToken($tokenB)->deleteJson('/api/v1/categories/'.$categoryA->ulid)->assertNotFound();

    $this->withToken($tokenB)->getJson('/api/v1/transactions/'.$transactionA->ulid)->assertNotFound();
    $this->withToken($tokenB)->patchJson('/api/v1/transactions/'.$transactionA->ulid, ['amount' => 1])->assertNotFound();
    $this->withToken($tokenB)->deleteJson('/api/v1/transactions/'.$transactionA->ulid)->assertNotFound();
});

test('stores payment method, upi app, merchant, reference and returns smart lookups', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $bank = Account::factory()->for($user)->create(['name' => 'HDFC Bank']);
    $food = Category::factory()->for($user)->create(['name' => 'Food', 'type' => CategoryType::Expense]);

    $this->withToken($token)->postJson('/api/v1/transactions', [
        'account_id' => $bank->ulid,
        'category_id' => $food->ulid,
        'type' => 'expense',
        'amount' => 35_000,
        'occurred_on' => '2026-12-20',
        'payment_method' => 'upi',
        'upi_app' => 'gpay',
        'merchant' => 'Swiggy',
        'reference_id' => 'UTR4356123456',
    ])->assertCreated()
        ->assertJsonPath('data.payment_method', 'upi')
        ->assertJsonPath('data.upi_app', 'gpay')
        ->assertJsonPath('data.merchant', 'Swiggy')
        ->assertJsonPath('data.reference_id', 'UTR4356123456');

    $this->withToken($token)
        ->getJson('/api/v1/transactions/lookups')
        ->assertOk()
        ->assertJsonPath('data.defaults.account_id', $bank->ulid)
        ->assertJsonPath('data.defaults.payment_method', 'upi')
        ->assertJsonPath('data.defaults.upi_app', 'gpay')
        ->assertJsonPath('data.recent_merchants.0.merchant', 'Swiggy')
        ->assertJsonPath('data.recent_merchants.0.category_id', $food->ulid);
});

test('reconciles account balance accurately by adjusting opening_balance and enforces isolation', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $otherToken = $otherUser->createToken('other')->plainTextToken;

    $bank = Account::factory()->for($user)->create([
        'name' => 'Demo Bank',
        'type' => AccountType::Bank,
        'opening_balance' => 0,
    ]);

    // +₹200 income, -₹500 expense -> current balance = -₹300 (-30000 paise)
    Transaction::factory()->for($user)->create([
        'account_id' => $bank->id,
        'category_id' => null,
        'type' => TransactionType::Income,
        'amount' => 20_000,
    ]);
    Transaction::factory()->for($user)->create([
        'account_id' => $bank->id,
        'category_id' => null,
        'type' => TransactionType::Expense,
        'amount' => 50_000,
    ]);

    // Set real bank balance to ₹1,200.50 (120050 paise) -> opening_balance = 150050 paise
    $this->withToken($token)
        ->postJson('/api/v1/accounts/'.$bank->ulid.'/reconcile', [
            'actual_balance' => 120_050,
        ])
        ->assertOk()
        ->assertJsonPath('data.opening_balance', 150_050)
        ->assertJsonPath('data.balance', 120_050);

    // Supports negative real balance (e.g. credit card balance owed)
    $this->withToken($token)
        ->postJson('/api/v1/accounts/'.$bank->ulid.'/reconcile', [
            'actual_balance' => -10_000,
        ])
        ->assertOk()
        ->assertJsonPath('data.opening_balance', 20_000)
        ->assertJsonPath('data.balance', -10_000);

    // Rejects invalid payload
    $this->withToken($token)
        ->postJson('/api/v1/accounts/'.$bank->ulid.'/reconcile', [
            'actual_balance' => 'not-an-int',
        ])
        ->assertUnprocessable();

    // Cross-user isolation
    $this->app['auth']->forgetGuards();
    $this->withToken($otherToken)
        ->postJson('/api/v1/accounts/'.$bank->ulid.'/reconcile', [
            'actual_balance' => 0,
        ])
        ->assertNotFound();
});
