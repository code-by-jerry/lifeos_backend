<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Savings\Enums\SavingsGoalStatus;
use App\Domain\Savings\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SavingsGoal>
 */
final class SavingsGoalFactory extends Factory
{
    protected $model = SavingsGoal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'name' => 'Emergency Fund',
            'target_amount' => 500_000, // ₹5,000.00
            'target_date' => now()->addMonths(6)->toDateString(),
            'status' => SavingsGoalStatus::Active,
        ];
    }
}
