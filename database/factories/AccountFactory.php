<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Money\Enums\AccountType;
use App\Domain\Money\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Account>
 */
final class AccountFactory extends Factory
{
    protected $model = Account::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'name' => fake()->unique()->words(2, true),
            'type' => AccountType::Bank,
            'opening_balance' => 0,
            'is_archived' => false,
        ];
    }
}
