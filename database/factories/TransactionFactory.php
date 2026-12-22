<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Money\Enums\TransactionSource;
use App\Domain\Money\Enums\TransactionType;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Transaction>
 */
final class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'account_id' => Account::factory(),
            'transfer_account_id' => null,
            'category_id' => Category::factory(),
            'loan_id' => null,
            'savings_contribution_id' => null,
            'type' => TransactionType::Expense,
            'amount' => 50_000, // ₹500.00
            'occurred_on' => now()->toDateString(),
            'note' => null,
            'source' => TransactionSource::Manual,
        ];
    }
}
