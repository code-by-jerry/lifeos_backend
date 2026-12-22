<?php

declare(strict_types=1);

use App\Domain\Money\Enums\CategoryType;
use App\Domain\Money\Import\StatementParser;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Http\Controllers\Api\V1\StatementImportController;
use App\Models\User;
use Illuminate\Http\UploadedFile;

test('parses synthetic Google Pay statement text accurately', function (): void {
    $sample = <<<'TEXT'
Google Pay
Transaction statement
01 Nov, 2026
07:57 AM
Received from Sample Friend
UPI reference number: 630500001111
Paid to Demo Bank 1234
₹300
01 Nov, 2026
01:23 PM
Paid to Swiggy Food
UPI reference number: 667100002222
Paid by Sample Bank 5678
₹251.50
24 Nov, 2026
11:21 PM
Self transfer to Sample Bank 5678
UPI reference number: 632800003333
Paid by Demo Bank 1234
₹700
TEXT;

    $parser = new StatementParser;
    $result = $parser->parseText($sample);

    expect($result['source_app'])->toBe('gpay')
        ->and($result['rows'])->toHaveCount(3)
        ->and($result['rows'][0]['type'])->toBe('income')
        ->and($result['rows'][0]['amount'])->toBe(30_000)
        ->and($result['rows'][0]['reference_id'])->toBe('630500001111')
        ->and($result['rows'][1]['type'])->toBe('expense')
        ->and($result['rows'][1]['amount'])->toBe(25_150)
        ->and($result['rows'][2]['type'])->toBe('transfer');
});

test('parses synthetic Paytm statement text with header year inference', function (): void {
    $sample = <<<'TEXT'
Paytm Statement for 20 NOV'26 - 19 DEC'26
19 Dec
6:44 AM
Sample Person
UPI ID: ******0000@ptyes on
UPI Ref No: 620400004444
Tag: # Money Received
Other UPI App - Google Pay
+ Rs.500
23 Nov
12:43 PM
Paid to Demo Travel
UPI Ref No: 618700005555
Tag: # Travel
Demo Bank - 50
- Rs.547.50
TEXT;

    $parser = new StatementParser;
    $result = $parser->parseText($sample);

    expect($result['source_app'])->toBe('paytm')
        ->and($result['rows'])->toHaveCount(2)
        ->and($result['rows'][0]['occurred_on'])->toBe('2026-12-19')
        ->and($result['rows'][0]['type'])->toBe('income')
        ->and($result['rows'][0]['amount'])->toBe(50_000)
        ->and($result['rows'][0]['upi_app'])->toBe('gpay')
        ->and($result['rows'][1]['occurred_on'])->toBe('2026-11-23')
        ->and($result['rows'][1]['type'])->toBe('expense')
        ->and($result['rows'][1]['amount'])->toBe(54_750)
        ->and($result['rows'][1]['upi_app'])->toBe('paytm');
});

test('parses single-line token-joined Google Pay output without merging adjacent digits', function (): void {
    $tokenStream = 'Transaction statement Sent ₹500 Received ₹300 Date & time Transaction details Amount '
        .'01 Nov, 2026 07:57 AM Received from Sample Friend UPI reference number: 630500001111 Paid to Demo Bank 1234 ₹300 '
        .'02 Nov, 2026 01:23 PM Paid to Sample Store UPI reference number: 667100002222 Paid by Sample Bank 5678 ₹250.50 '
        .'03 Nov, 2026 10:57 PM Paid to Music App Pvt Ltd UPI reference number: 632800003333 Paid by Demo Bank 1234 ₹249.50';

    $parser = new StatementParser;
    $result = $parser->parseText($tokenStream);

    expect($result['source_app'])->toBe('gpay')
        ->and($result['rows'])->toHaveCount(3)
        ->and($result['rows'][0]['amount'])->toBe(30_000)
        ->and($result['rows'][0]['merchant'])->toBe('Sample Friend')
        ->and($result['rows'][0]['account_hint'])->toBe('Demo Bank 1234')
        ->and($result['rows'][1]['amount'])->toBe(25_050)
        ->and($result['rows'][1]['merchant'])->toBe('Sample Store')
        ->and($result['rows'][2]['amount'])->toBe(24_950)
        ->and($result['rows'][2]['type'])->toBe('expense');
});

test('detects line-wrapped Google Pay tag inside Paytm statement rows', function (): void {
    $sample = <<<'TEXT'
Paytm Statement for 20 NOV'26 - 19 DEC'26
19 Dec
6:44 AM
Sample Person
UPI ID: ******0000@ptyes on
UPI Ref No: 620400004444
Tag:
# Money Received
Other UPI 
App - Google 
Pay
+ Rs.500
TEXT;

    $parser = new StatementParser;
    $result = $parser->parseText($sample);

    expect($result['source_app'])->toBe('paytm')
        ->and($result['rows'])->toHaveCount(1)
        ->and($result['rows'][0]['upi_app'])->toBe('gpay')
        ->and($result['rows'][0]['amount'])->toBe(50_000)
        ->and($result['rows'][0]['account_hint'])->toBe('Other UPI App');
});

test('confirm import inserts new rows and skips duplicate UTR reference IDs', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $account = Account::factory()->for($user)->create();
    $food = Category::factory()->for($user)->create(['name' => 'Food & Dining', 'type' => CategoryType::Expense]);

    // Existing row from GPay
    Transaction::factory()->for($user)->create([
        'account_id' => $account->id,
        'category_id' => $food->id,
        'reference_id' => '999900001111',
    ]);

    $response = $this->withToken($token)->postJson('/api/v1/transactions/import/confirm', [
        'account_id' => $account->ulid,
        'rows' => [
            [
                'occurred_on' => '2026-11-28',
                'type' => 'expense',
                'amount' => 40_000,
                'category_id' => $food->ulid,
                'payment_method' => 'upi',
                'upi_app' => 'paytm',
                'merchant' => 'Duplicate Merchant',
                'reference_id' => '999900001111', // same UTR -> skipped!
            ],
            [
                'occurred_on' => '2026-11-29',
                'type' => 'expense',
                'amount' => 25_000,
                'category_id' => $food->ulid,
                'payment_method' => 'upi',
                'upi_app' => 'gpay',
                'merchant' => 'New Merchant',
                'reference_id' => '999900002222', // new UTR -> imported!
            ],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.imported_count', 1)
        ->assertJsonPath('data.skipped_count', 1);

    expect($response->json('data.imported_count'))->toBe(1)
        ->and(Transaction::query()->where('user_id', $user->id)->where('source', 'import')->count())->toBe(1);
});

test('confirm import supports per-row multi-account mapping and rejects foreign account IDs', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $bankA = Account::factory()->for($user)->create(['name' => 'Demo Bank 1111']);
    $bankB = Account::factory()->for($user)->create(['name' => 'Sample Bank 2222']);
    $foreignAccount = Account::factory()->for($otherUser)->create(['name' => 'Other User Bank']);

    // Multi-account import succeeds without top-level account_id.
    $this->withToken($token)->postJson('/api/v1/transactions/import/confirm', [
        'rows' => [
            [
                'account_id' => $bankA->ulid,
                'occurred_on' => '2026-11-01',
                'type' => 'expense',
                'amount' => 10_000,
                'merchant' => 'Merchant A',
                'reference_id' => '888800001111',
            ],
            [
                'account_id' => $bankB->ulid,
                'occurred_on' => '2026-11-02',
                'type' => 'income',
                'amount' => 25_000,
                'merchant' => 'Sender B',
                'reference_id' => '888800002222',
            ],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.imported_count', 2)
        ->assertJsonPath('data.skipped_count', 0);

    expect(Transaction::query()->where('user_id', $user->id)->where('account_id', $bankA->id)->count())->toBe(1)
        ->and(Transaction::query()->where('user_id', $user->id)->where('account_id', $bankB->id)->count())->toBe(1);

    // Rejects another user's account_id atomically (no rows inserted).
    $badResponse = $this->withToken($token)->postJson('/api/v1/transactions/import/confirm', [
        'rows' => [
            [
                'account_id' => $bankA->ulid,
                'occurred_on' => '2026-11-03',
                'type' => 'expense',
                'amount' => 5_000,
                'reference_id' => '888800003333',
            ],
            [
                'account_id' => $foreignAccount->ulid,
                'occurred_on' => '2026-11-04',
                'type' => 'expense',
                'amount' => 6_000,
                'reference_id' => '888800004444',
            ],
        ],
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed');

    expect($badResponse->json('error.fields'))->toHaveKey('rows.1.account_id');

    expect(Transaction::query()->where('user_id', $user->id)->where('reference_id', '888800003333')->exists())->toBeFalse();
});

test('preview matches existing accounts by last 4 digits and brand suffix', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $hdfc = Account::factory()->for($user)->create(['name' => 'HDFC Bank 4321']);
    $axis = Account::factory()->for($user)->create(['name' => 'Axis Bank 8765']);

    $csv = implode("\n", [
        'date,description,amount,type,reference',
        '2026-11-10,Coffee Shop,150,expense,777700001111',
    ]);

    $preview = $this->withToken($token)->post('/api/v1/transactions/import/preview', [
        'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
    ])->assertOk();

    expect($preview->json('data.detected_accounts'))->toBeArray()
        ->and($preview->json('data.total_rows'))->toBe(1);

    // Direct reflection sanity check of matching helper via preview endpoint on PDF is covered by bank hints:
    $controller = new StatementImportController;
    $method = new ReflectionMethod($controller, 'matchAccountByHint');
    $accounts = collect([$hdfc, $axis]);

    expect($method->invoke($controller, $accounts, 'HDFC Bank 4321')?->ulid)->toBe($hdfc->ulid)
        ->and($method->invoke($controller, $accounts, 'Axis Bank - 65')?->ulid)->toBe($axis->ulid)
        ->and($method->invoke($controller, $accounts, 'Other UPI App'))->toBeNull();
});
