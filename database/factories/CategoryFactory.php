<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Money\Enums\CategoryType;
use App\Domain\Money\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
final class CategoryFactory extends Factory
{
    protected $model = Category::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'parent_id' => null,
            'name' => fake()->word(),
            'type' => CategoryType::Expense,
            'icon' => 'tag',
            'color' => '#64748b',
        ];
    }
}
