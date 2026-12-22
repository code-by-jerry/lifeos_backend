<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Money\Models\Budget;
use App\Domain\Money\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Budget>
 */
final class BudgetFactory extends Factory
{
    protected $model = Budget::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'category_id' => Category::factory(),
            'month' => now()->startOfMonth()->toDateString(),
            'limit_amount' => 1_000_000, // ₹10,000.00
        ];
    }
}
